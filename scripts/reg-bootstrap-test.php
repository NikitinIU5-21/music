<?php
declare(strict_types=1);
require __DIR__.'/reg-bootstrap-preview.php';
require __DIR__.'/reg-bootstrap-publish.php';

final class BootstrapFixtureStatement extends PDOStatement {
    public function __construct(private mixed $value) {}
    public function execute(?array $params=null): bool { return true; }
    public function fetchColumn(int $column=0): mixed { return $this->value; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array { return $this->value; }
}
final class BootstrapFixturePDO extends PDO {
    public function __construct() {}
    public string $database='u3753675_myvocaldiary';
    public array $tables=[];
    public int $objects=0;
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false {
        return new BootstrapFixtureStatement(match($query){
            'SELECT DATABASE()'=>$this->database,
            'SHOW FULL TABLES'=>$this->tables,
            default=>throw new LogicException('Unexpected query '.$query),
        });
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if(!str_contains($query,'information_schema.'))throw new LogicException('Unexpected prepare '.$query);
        return new BootstrapFixtureStatement($this->objects);
    }
}
function bootstrapEnsure(bool $ok):void{if(!$ok)throw new LogicException('Bootstrap assertion failed');}
function bootstrapReject(callable $fn,string $message):void{
    try{$fn();}catch(RuntimeException $e){bootstrapEnsure($e->getMessage()===$message);return;}
    throw new LogicException('Expected Bootstrap rejection: '.$message);
}
$home=sys_get_temp_dir().'/mvd-bootstrap-fixture-'.bin2hex(random_bytes(12));
$private=$home.'/myvocaldiary-private';
$public=$home.'/www/myvocaldiary.ru';
mkdir($private,0700,true);mkdir($public,0700,true);
file_put_contents($private.'/app-config.php','<?php return [];');chmod($private.'/app-config.php',0600);
$db=new BootstrapFixturePDO();
try{
    $baseline=bootstrapPreview($db,$home);
    bootstrapEnsure($baseline===['baseline'=>'BOOTSTRAP','public_files'=>[],'table_count'=>0,'backup_required'=>false]);
    file_put_contents($public.'/index.html','stale');bootstrapReject(fn()=>bootstrapPreview($db,$home),'Public directory must be empty');unlink($public.'/index.html');
    mkdir($private.'/backups',0700);bootstrapReject(fn()=>bootstrapPreview($db,$home),'Unexpected backup directory');rmdir($private.'/backups');
    mkdir($private.'/releases',0700);bootstrapReject(fn()=>bootstrapPreview($db,$home),'Unexpected release directory');rmdir($private.'/releases');
    file_put_contents($private.'/app-config-runtime.php','<?php');bootstrapReject(fn()=>bootstrapPreview($db,$home),'Runtime activation config already exists');unlink($private.'/app-config-runtime.php');
    file_put_contents($private.'/installed-release.json','{}');bootstrapReject(fn()=>bootstrapPreview($db,$home),'Managed release already exists');unlink($private.'/installed-release.json');
    $db->tables=[['unexpected_table']];bootstrapReject(fn()=>bootstrapPreview($db,$home),'Bootstrap requires empty database');$db->tables=[];
    $db->database='wrong_database';bootstrapReject(fn()=>bootstrapPreview($db,$home),'Unexpected database');$db->database='u3753675_myvocaldiary';
    $db->objects=1;bootstrapReject(fn()=>bootstrapPreview($db,$home),'Unexpected database objects');$db->objects=0;

    $stage=$home.'/stage';mkdir($stage.'/public',0700,true);
    foreach(['registration-client.js','registration-ui.js','registration.html'] as $name)file_put_contents($stage.'/public/'.$name,'asset-'.$name);
    $files=bootstrapPublicFiles($stage,str_repeat('a',40));
    bootstrapEnsure(isset($files['registration.html'],$files['registration-client.js'],$files['registration-ui.js']));
    bootstrapEnsure(!isset($files['index.html'])&&str_contains($files['index.php'],'app-config-runtime.php')&&!str_contains($files['index.php'],"/app-config.php'"));
    $apply=file_get_contents(__DIR__.'/reg-bootstrap-apply.php');
    $migrate=file_get_contents(__DIR__.'/reg-bootstrap-migrate.php');
    $runtime=file_get_contents(__DIR__.'/reg-bootstrap-runtime-config.php');
    $preflight=file_get_contents(__DIR__.'/reg-preflight.php');
    bootstrapEnsure(!str_contains($apply,'createBootstrapBackup')&&!str_contains($apply,'BACKUP_VERIFIED'));
    bootstrapEnsure(!str_contains($migrate,'Completed backup required')&&!str_contains($migrate,'$backupDir'));
    foreach(["'registrationEnabled'=>true","'liveRegistrationUi'=>true","'legalDocumentsPublished'=>true"] as $flag)bootstrapEnsure(str_contains($runtime,$flag));
    bootstrapEnsure(str_contains($runtime,"'emailDeliveryEnabled']??null")&&str_contains($runtime,"'telegramEnabled']??null"));
    bootstrapEnsure(str_contains($runtime,"'maintenanceGateRoot'=>__DIR__.'/maintenance-gate'"));
    $gatePosition=strpos($apply,'$gate->withMaintenance');
    $deploymentPosition=strpos($apply,'withDeploymentLock');
    bootstrapEnsure($gatePosition!==false&&$deploymentPosition!==false&&$gatePosition<$deploymentPosition);
    bootstrapEnsure(str_contains($apply,'verifyBootstrapPublishedState')&&str_contains($apply,'publishBootstrap($home,$stage,$target,$baseline,false)'));
    bootstrapEnsure(str_contains($preflight,'FilesystemMaintenanceGate')&&str_contains($preflight,'withRuntime($inventory)'));
    echo "BOOTSTRAP_TEST_OK\n";
}finally{
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($home,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $entry){if($entry->isDir())rmdir($entry->getPathname());else unlink($entry->getPathname());}
    rmdir($home);
}
