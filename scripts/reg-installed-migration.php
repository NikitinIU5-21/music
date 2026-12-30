<?php
declare(strict_types=1);
require_once __DIR__.'/reg-migration-journal.php';

const STUDENT_MIGRATION_ID = 'mvd/004_student_connections';
const STUDENT_MIGRATION_PATH = 'database/mysql/004_student_connections.sql';
const BOOKING_MIGRATIONS = ['mvd/005_teacher_week','mvd/006_teacher_exceptions','mvd/007_booking_status'];

/** Only the reviewed, additive student migration may extend the installed plan. */
function installedMigrationDelta(array $old, array $new, array $pending, bool $allow): array {
    if (!$allow && $old === $new && $pending === []) return [];
    if ($allow && count($new) === count($old)+1 && array_slice($new,0,count($old)) === $old) {
        $entry = $new[count($old)];
        if (($entry['id']??null) === STUDENT_MIGRATION_ID && ($entry['path']??null) === STUDENT_MIGRATION_PATH
            && $pending === [STUDENT_MIGRATION_ID]) return [$entry];
    }
    if ($allow && array_slice($new,0,count($old)) === $old && $pending === BOOKING_MIGRATIONS) {
        $delta=array_slice($new,count($old));
        if (array_column($delta,'id')===BOOKING_MIGRATIONS && array_column($delta,'path')===array_map(static fn($id)=>'database/mysql/'.substr($id,4).'.sql',BOOKING_MIGRATIONS)) return $delta;
    }
    throw new RuntimeException('Unexpected installed migration plan');
}

function requireStudentMigrationLock(PDO $pdo): void {
    $db = $pdo->query('SELECT DATABASE()')->fetchColumn();
    $fixture = $db === 'myvocaldiary_test' && getenv('CI') === 'true' && getenv('MVD_SYNTHETIC_TEST_ONLY') === 'yes';
    if (($db !== 'u3753675_myvocaldiary' && !$fixture) ||
        (int)$pdo->query("SELECT IS_USED_LOCK('mvd_u3753675_deploy') = CONNECTION_ID()")->fetchColumn() !== 1) {
        throw new RuntimeException('Student migration requires database deployment lock');
    }
}

function dumpOption(string $value): string {
    if (str_contains($value,"\0")) throw new RuntimeException('Invalid dump option');
    return '"'.strtr($value,["\\"=>"\\\\",'"'=>'\\"',"\n"=>'\\n',"\r"=>'\\r',"\t"=>'\\t']).'"';
}

/** Build only the options corresponding to the already verified PDO connection. */
function studentDumpOptions(array $db, string $database): string {
    if (!is_string($db['dsn']??null) || !str_starts_with($db['dsn'],'mysql:') ||
        !is_string($db['user']??null) || $db['user']==='' || !is_string($db['password']??null)) {
        throw new RuntimeException('Invalid dump configuration');
    }
    $options=[];
    foreach (explode(';',substr($db['dsn'],6)) as $part) {
        if ($part==='') continue;
        [$key,$value]=array_pad(explode('=',$part,2),2,null);
        if (!in_array($key,['host','port','dbname','charset','unix_socket'],true) || $value===null || $value==='' || isset($options[$key])) {
            throw new RuntimeException('Unsupported dump DSN');
        }
        $options[$key]=$value;
    }
    if (($options['dbname']??null)!==$database) throw new RuntimeException('Unexpected dump database');
    if (isset($options['port']) && (!ctype_digit($options['port']) || (int)$options['port']<1 || (int)$options['port']>65535)) throw new RuntimeException('Invalid dump port');
    $result="[client]\nuser=".dumpOption($db['user'])."\npassword=".dumpOption($db['password'])."\n";
    foreach (['host'=>'host','port'=>'port','unix_socket'=>'socket'] as $key=>$option) {
        if (isset($options[$key])) $result.=$option.'='.dumpOption($options[$key])."\n";
    }
    return $result;
}

/** Full consistent InnoDB dump, retained privately on the server, never uploaded. */
function backupStudentMigration(PDO $pdo,array $db,string $parent,string $target,string $scratch): string {
    requireStudentMigrationLock($pdo);
    if (!preg_match('/^[a-f0-9]{40}$/D',$target) || realpath($parent)!==$parent ||
        is_link($parent) || (fileperms($parent)&0777)!==0700 || realpath($scratch)!==$scratch ||
        is_link($scratch) || (fileperms($scratch)&0777)!==0700) throw new RuntimeException('Unsafe database backup root');
    $database=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    $tables=$pdo->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_KEY_PAIR);
    if (count($tables)!==29 || array_filter($tables,static fn($e)=>$e!=='InnoDB')!==[]) throw new RuntimeException('Unexpected database backup inventory');
    $dir=$parent.'/database-'.$target.'-'.bin2hex(random_bytes(12));
    if (!mkdir($dir,0700)) throw new RuntimeException('Cannot prepare database backup');
    $options=$scratch.'/dump-'.bin2hex(random_bytes(12)).'.cnf';
    $dump=$dir.'/database.sql';
    $error=$scratch.'/dump-'.bin2hex(random_bytes(12)).'.stderr';
    try {
        $config=studentDumpOptions($db,$database);
        $h=fopen($options,'x');
        if (!$h) throw new RuntimeException('Cannot prepare dump credentials');
        try {
            if (!chmod($options,0600) || fwrite($h,$config)!==strlen($config) || !fflush($h)) throw new RuntimeException('Cannot prepare dump credentials');
        } finally { fclose($h); }
        $command=['mysqldump','--defaults-file='.$options,'--single-transaction','--quick','--skip-lock-tables','--no-tablespaces','--hex-blob','--default-character-set=utf8mb4','--comments','--dump-date','--quote-names'];
        // MySQL supports this option; MariaDB clients do not. Avoid global GTID data in backups.
        $help=[];
        exec('mysqldump --help 2>/dev/null',$help,$helpStatus);
        if ($helpStatus!==0) throw new RuntimeException('mysqldump unavailable');
        if (str_contains(implode("\n",$help),'--set-gtid-purged')) $command[]='--set-gtid-purged=OFF';
        $command[]=$database;
        $process=proc_open($command,[0=>['file','/dev/null','r'],1=>['file',$dump,'w'],2=>['file',$error,'w']],$pipes);
        if (!is_resource($process) || proc_close($process)!==0) throw new RuntimeException('Database backup failed');
        clearstatcache(true,$dump);
        if (!is_file($dump) || !chmod($dump,0600) || filesize($dump)<100) throw new RuntimeException('Incomplete database backup');
        $f=fopen($dump,'r+b');
        if (!$f) throw new RuntimeException('Cannot verify database backup');
        try {
            $dumpTables=[];
            while (($line=fgets($f,16384))!==false) {
                if (preg_match('/^CREATE TABLE `([a-zA-Z0-9_]+)` /D',$line,$match)) $dumpTables[]=$match[1];
            }
            sort($dumpTables,SORT_STRING);
            $expectedTables=array_keys($tables);
            sort($expectedTables,SORT_STRING);
            if ($dumpTables!==$expectedTables) throw new RuntimeException('Database backup table inventory mismatch');
            fseek($f,-min(4096,filesize($dump)),SEEK_END);
            $tail=stream_get_contents($f);
            if (!is_string($tail) || !preg_match('/^-- Dump completed on /m',$tail) || !fsync($f)) throw new RuntimeException('Incomplete database backup');
        } finally { fclose($f); }
        $hash=hash_file('sha256',$dump);
        if (!is_string($hash)) throw new RuntimeException('Cannot hash database backup');
        $receipt=json_encode(['database'=>$database,'target'=>$target,'sha256'=>$hash,'bytes'=>filesize($dump),'tables'=>count($tables)],JSON_THROW_ON_ERROR);
        $marker=$dir.'/verified.json';
        if (file_put_contents($marker,$receipt,LOCK_EX)!==strlen($receipt) || !chmod($marker,0600) ||
            !hash_equals($hash,hash_file('sha256',$dump))) throw new RuntimeException('Cannot verify database backup');
        return $dir;
    } finally {
        if (is_file($options)) unlink($options);
        if (is_file($error)) unlink($error);
    }
}

/** MySQL DDL commits implicitly. Journal a failed or interrupted migration and do not replay. */
function applyStudentMigration(PDO $pdo,string $stage,array $plan,array $entry,string $backup,string $target): void {
    requireStudentMigrationLock($pdo);
    if ($pdo->inTransaction()) throw new RuntimeException('Migration requires no active transaction');
    if (!in_array($entry['id']??null,array_merge([STUDENT_MIGRATION_ID],BOOKING_MIGRATIONS),true) || ($entry['path']??null)!=='database/mysql/'.substr($entry['id'],4).'.sql' ||
        inspectMigrationJournal($pdo,$plan)!==['bootstrap'=>false,'pending'=>[$entry]]) throw new RuntimeException('Unexpected pending migration');
    if (realpath($backup)!==$backup || is_link($backup) || (fileperms($backup)&0777)!==0700 ||
        !preg_match('/^[a-f0-9]{40}$/D',$target) || !str_starts_with(basename($backup),'database-'.$target.'-')) throw new RuntimeException('Verified database backup required');
    $marker=$backup.'/verified.json';
    $dump=$backup.'/database.sql';
    if (!is_file($marker) || is_link($marker) || !is_file($dump) || is_link($dump) ||
        (fileperms($marker)&0777)!==0600 || (fileperms($dump)&0777)!==0600) throw new RuntimeException('Verified database backup required');
    $receipt=json_decode(file_get_contents($marker),true,512,JSON_THROW_ON_ERROR);
    if (($receipt['database']??null)!==$pdo->query('SELECT DATABASE()')->fetchColumn() || ($receipt['target']??null)!==$target ||
        ($receipt['tables']??null)!==29 || ($receipt['bytes']??null)!==filesize($dump) || !is_string($receipt['sha256']??null) ||
        !hash_equals($receipt['sha256'],hash_file('sha256',$dump))) throw new RuntimeException('Verified database backup required');
    $sql=file_get_contents($stage.'/'.$entry['path']);
    if ($sql===false || !hash_equals($entry['sha256'],hash('sha256',$sql))) throw new RuntimeException('Student migration changed');
    $insert=$pdo->prepare("INSERT INTO mvd_deploy_migrations (migration_id,sha256,status) VALUES (?,?,'running')");
    $finish=$pdo->prepare("UPDATE mvd_deploy_migrations SET status=?, finished_at=CURRENT_TIMESTAMP WHERE migration_id=? AND status='running'");
    $insert->execute([$entry['id'],$entry['sha256']]);
    try {
        $pdo->exec($sql);
        $finish->execute(['applied',$entry['id']]);
        if ($finish->rowCount()!==1 || inspectMigrationJournal($pdo,$plan)['pending']!==[]) throw new RuntimeException('Incomplete student migration');
    } catch (Throwable $e) {
        $finish->execute(['failed',$entry['id']]);
        throw new RuntimeException('Student migration failed; inspect journal and backup');
    }
}
