<?php
declare(strict_types=1);
require_once __DIR__.'/reg-stage-release.php';
require_once __DIR__.'/reg-deployment-lock.php';
require_once __DIR__.'/reg-migration-journal.php';
require_once __DIR__.'/reg-installed-publish.php';
require_once __DIR__.'/reg-installed-migration.php';

function approvedInstalledPackage(string $report,string $source,string $target,string $baseline,string $digest,bool $allowMigration=false): array {
    if (!preg_match('/^[a-f0-9]{40}$/D',$target) || !preg_match('/^[a-f0-9]{40}$/D',$baseline) || $target===$baseline || !preg_match('/^[a-f0-9]{64}$/D',$digest)) throw new RuntimeException('Invalid approval');
    $sums='';
    foreach (['release.json','baseline.json','bundle.tar.gz'] as $name) {
        $path=$report.'/'.$name;
        if (!is_file($path) || is_link($path)) throw new RuntimeException('Missing report');
        $sums.=hash_file('sha256',$path)."  ".$name."\n";
    }
    if (!installedHash($report.'/SHA256SUMS',$digest) || file_get_contents($report.'/SHA256SUMS')!==$sums) throw new RuntimeException('Approval mismatch');
    $release=json_decode(file_get_contents($report.'/release.json'),true,512,JSON_THROW_ON_ERROR);
    $inventory=json_decode(file_get_contents($report.'/baseline.json'),true,512,JSON_THROW_ON_ERROR);
    if ($release!==releasePlan($source,$baseline,$target)) throw new RuntimeException('Release mismatch');
    if (($inventory['baseline']??null)!==$baseline || ($inventory['table_count']??null)!==29 || !in_array($inventory['pending']??null,$allowMigration?[[STUDENT_MIGRATION_ID],BOOKING_MIGRATIONS]:[[]],true) || ($inventory['backup_required']??null)!==true) throw new RuntimeException('Unexpected pending migration in Preview');
    return [$release,$inventory];
}

/**
 * Installed Apply preserves the production configuration byte-for-byte.
 * The live UI gate was introduced after some installations were configured;
 * an absent key has the same safe meaning as false. Required backend/legal
 * gates remain strict booleans. If the optional UI key exists, it must be bool.
 */
function validateInstalledApplyConfig(array $config): void {
    if (($config['applicationId']??null)!=='myvocaldiary') throw new RuntimeException('Invalid application config');
    foreach (['registrationEnabled','legalDocumentsPublished'] as $flag) {
        if (!is_bool($config[$flag]??null)) throw new RuntimeException('Invalid required feature flag types');
    }
    if (array_key_exists('liveRegistrationUi',$config) && !is_bool($config['liveRegistrationUi'])) {
        throw new RuntimeException('Invalid optional live UI flag type');
    }
}

function requireInstalledInventory(PDO $pdo,string $home,string $baseline,array $plan,array $approved): void {
    $history=inspectMigrationJournal($pdo,$plan);
    $actual=['baseline'=>$baseline,'public_files'=>installedFiles($home,$baseline),
        'table_count'=>count($pdo->query('SHOW TABLES')->fetchAll()),'pending'=>array_column($history['pending'],'id'),'backup_required'=>true];
    if ($history['bootstrap'] || $actual!==$approved) throw new RuntimeException('Installed inventory or journal changed');
}
if (realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__) {
    $phase='APPROVAL';
    try {
        if (PHP_SAPI!=='cli' || $argc!==7) throw new RuntimeException('Invalid invocation');
        [, $report,$source,$target,$baseline,$digest,$migrationFlag]=$argv;
        if (!in_array($migrationFlag,['true','false'],true)) throw new RuntimeException('Invalid migration approval');
        $allowMigration=$migrationFlag==='true';
        $home=realpath(getenv('HOME'));
        $private=$home.'/myvocaldiary-private';
        $incoming=dirname(__DIR__);
        if ($home!=='/var/www/u3753675/data' || realpath($private)!==$private || (fileperms($private)&0777)!==0700
            || !str_starts_with($incoming,$private.'/incoming-installed-') || realpath($incoming)!==$incoming
            || $report!==$incoming.'/report' || $source!==$incoming.'/source') throw new RuntimeException('Unexpected deployment root');
        [$approved,$inventory]=approvedInstalledPackage($report,$source,$target,$baseline,$digest,$allowMigration);
        $phase='CONFIGURATION';
        $path=$private.'/app-config.php';
        if (is_link($path)||!is_file($path)||(fileperms($path)&0777)!==0600) throw new RuntimeException('Unsafe configuration');
        $configHash=hash_file('sha256',$path);
        $config=require $path;
        validateInstalledApplyConfig($config);
        $guard=static function() use ($path,$configHash): void {
            if (!installedHash($path,$configHash) || (fileperms($path)&0777)!==0600) throw new RuntimeException('Configuration drift');
        };
        $db=$config['database'];
        if (!is_string($db['dsn']??null) || !str_starts_with($db['dsn'],'mysql:')) throw new RuntimeException('Invalid database config');
        $pdo=new PDO($db['dsn'],$db['user'],$db['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
        $phase='LOCK_OR_INVENTORY';
        withDeploymentLock($pdo,$home,function() use ($pdo,$home,$private,$source,$target,$baseline,$approved,$inventory,$guard,$db,$allowMigration,$incoming,&$phase) {
            $pdo->exec('START TRANSACTION READ ONLY');
            try {
                $guard();
                $delta=installedMigrationDelta(migrationPlan($private.'/releases/'.$baseline),$approved['migrations'],$inventory['pending'],$allowMigration);
                requireInstalledInventory($pdo,$home,$baseline,$approved['migrations'],$inventory);
                if ($delta!==[]) {
                    $pdo->exec('ROLLBACK');
                    $phase='DATABASE_BACKUP';
                    $guard();
                    $databaseBackup=backupStudentMigration($pdo,$db,$private.'/backups',$target,$incoming);
                    $guard();
                }
                $phase='STAGING';
                $stage=stageVerifiedRelease($source,$home,$approved,$baseline);
                requireInstalledInventory($pdo,$home,$baseline,$approved['migrations'],$inventory);
                if ($delta!==[]) {
                    $phase='MIGRATIONS';
                    foreach ($delta as $entry) {
                        $index=array_search($entry['id'],array_column($approved['migrations'],'id'),true);
                        applyStudentMigration($pdo,$stage,array_slice($approved['migrations'],0,$index+1),$entry,$databaseBackup,$target);
                    }
                    $inventory['pending']=[];
                    requireInstalledInventory($pdo,$home,$baseline,$approved['migrations'],$inventory);
                    $pdo->exec('START TRANSACTION READ ONLY');
                }
                $phase='PUBLICATION';
                publishInstalled($home,$stage,$target,$baseline,$inventory['public_files'],static function(string $stage,array $files): void { bootstrapHttpCheck($files); },$guard);
                $phase='COMMITTED';
                $guard();
                $published=bootstrapPublicFiles($stage,$target);
                $expectedHashes=array_map(static fn($v)=>hash('sha256',$v),$published);
                ksort($expectedHashes);
                if (installedFiles($home,$target)!==$expectedHashes) throw new RuntimeException('Committed inventory mismatch');
            } finally { if ($pdo->inTransaction()) $pdo->exec('ROLLBACK'); }
        });
        echo ($allowMigration?"INSTALLED_MIGRATIONS_APPLIED ":"INSTALLED_CODE_APPLIED ").$target.PHP_EOL;
    } catch (Throwable $e) {
        $message=$e->getMessage();
        $detail=in_array($message,['PUBLICATION_ROLLED_BACK','PUBLICATION_RECOVERY_REQUIRED'],true)?' '.$message:'';
        fwrite(STDERR,"INSTALLED_APPLY_FAILED ".$phase.$detail."; inspect marker and public hashes; do not retry automatically\n");
        exit(1);
    }
}
