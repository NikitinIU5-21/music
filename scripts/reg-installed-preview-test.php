<?php
declare(strict_types=1);
require __DIR__.'/reg-installed-preview.php';
require __DIR__.'/reg-migration-journal.php';

// No network, actual database, or production paths: only the exact SELECT/SHOW
// operations are accepted. Unexpected statements fail the fixture.
final class PreviewStatement extends PDOStatement {
    public function __construct(private array $rows) {}
    public function fetchColumn(int $column = 0): mixed { return array_values($this->rows[0])[$column] ?? false; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
        return $mode === PDO::FETCH_COLUMN ? array_map(static fn($r)=>array_values($r)[0],$this->rows) : $this->rows;
    }
}
final class PreviewDatabase extends PDO {
    public string $database = 'u3753675_myvocaldiary';
    public array $tables;
    public array $journal;
    public function __construct(array $plan) {
        $this->tables = array_merge([['mvd_deploy_migrations']],array_map(static fn($i)=>['fixture_'.$i],range(1,26)));
        $this->journal = array_map(static fn($m)=>['migration_id'=>$m['id'],'sha256'=>$m['sha256'],'status'=>'applied'],$plan);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        return new PreviewStatement(match ($query) {
            'SELECT DATABASE()' => [[$this->database]],
            'SHOW TABLES' => $this->tables,
            'SELECT migration_id, sha256, status FROM mvd_deploy_migrations ORDER BY sequence_no' => $this->journal,
            default => throw new LogicException('Unexpected SQL: '.$query),
        });
    }
}
function check(bool $ok): void { if (!$ok) throw new LogicException('Assertion failed'); }
function rejected(callable $fn): void {
    try { $fn(); } catch (RuntimeException $e) { return; }
    throw new LogicException('Expected rejection');
}
$home = sys_get_temp_dir().'/mvd-preview-test-'.bin2hex(random_bytes(12));
if (!mkdir($home,0700)) throw new RuntimeException('Fixture creation failed');
try {
    $sha = str_repeat('a',40);
    $private = $home.'/myvocaldiary-private';
    $public = $home.'/www/myvocaldiary.ru';
    $source = $private.'/releases/'.$sha.'/public';
    mkdir($public,0700,true);
    mkdir($source,0700,true);
    $files = [];
    foreach (['index.php','legal.php','register.php','registration-client.js','registration-ui.js','registration.html','telegram-webhook.php'] as $name) {
        file_put_contents($public.'/'.$name,$name);
        file_put_contents($source.'/'.$name,$name);
        $files[$name] = hash('sha256',$name);
    }
    file_put_contents($private.'/installed-release.json',json_encode(['version'=>1,'target'=>$sha,'public_files'=>$files],JSON_THROW_ON_ERROR));
    $plan = [['id'=>'fixture-one','sha256'=>str_repeat('b',64)]];
    $db = new PreviewDatabase($plan);
    $inventory = fn(array $config)=>installedPreviewInventory($db,$home,$sha,$plan,$config);
    $expected = ['baseline'=>$sha,'public_files'=>$files,'table_count'=>27,'pending'=>[],'backup_required'=>true];
    foreach ([false,true] as $enabled) {
        check($inventory(['registrationEnabled'=>$enabled])===$expected);
    }
    foreach ([[],['registrationEnabled'=>null],['registrationEnabled'=>'true'],['registrationEnabled'=>1]] as $invalid) {
        rejected(fn()=>$inventory($invalid));
    }
    $active = ['registrationEnabled'=>true,'liveRegistrationUi'=>false,'legalDocumentsPublished'=>true];
    check($inventory($active)===$expected);
    $db->database = 'wrong_database';
    rejected(fn()=>$inventory($active));
    $db->database = 'u3753675_myvocaldiary';
    rejected(fn()=>installedPreviewInventory($db,$home,str_repeat('c',40),$plan,$active));
    file_put_contents($public.'/index.php','drift');
    rejected(fn()=>$inventory($active));
    file_put_contents($public.'/index.php','index.php');
    $db->journal[0]['status'] = 'failed';
    rejected(fn()=>$inventory($active));
    $db->journal[0]['status'] = 'applied';
    $db->journal = [];
    check($inventory($active)['pending']===['fixture-one']);
    $db->tables = [];
    rejected(fn()=>$inventory($active));
    echo "INSTALLED_PREVIEW_TEST_OK\n";
} finally {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($home,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $entry) { if ($entry->isDir()) rmdir($entry->getPathname()); else unlink($entry->getPathname()); }
    rmdir($home);
}
