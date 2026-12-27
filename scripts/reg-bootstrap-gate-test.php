<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('CI')!=='true'||getenv('MVD_SYNTHETIC_TEST_ONLY')!=='yes')throw new RuntimeException('CI only');
require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/reg-bootstrap-preview.php';
require __DIR__.'/reg-bootstrap-gate.php';

final class BootstrapGateFixtureStatement extends PDOStatement {
    public function __construct(private mixed $value) {}
    public function execute(?array $params=null):bool{return true;}
    public function fetchColumn(int $column=0):mixed{return $this->value;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->value;}
}
final class BootstrapGateFixturePDO extends PDO {
    public function __construct() {}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
        return new BootstrapGateFixtureStatement(match($query){
            'SELECT DATABASE()'=>'u3753675_myvocaldiary',
            'SHOW FULL TABLES'=>[],
            default=>throw new LogicException('Unexpected query '.$query),
        });
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        if(!str_contains($query,'information_schema.'))throw new LogicException('Unexpected prepare '.$query);
        return new BootstrapGateFixtureStatement(0);
    }
}
function gateCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function gateReject(Closure $work,string $message):void{
    try{$work();}catch(RuntimeException $e){gateCheck(str_contains($e->getMessage(),$message),'Unexpected rejection: '.$e->getMessage());return;}
    throw new RuntimeException('Expected rejection: '.$message);
}

$home=sys_get_temp_dir().'/mvd-bootstrap-gate-test-'.bin2hex(random_bytes(12));
$private=$home.'/myvocaldiary-private';
$public=$home.'/www/myvocaldiary.ru';
if(!mkdir($private,0700,true)||!mkdir($public,0700,true))throw new RuntimeException('Cannot create fixture roots');
file_put_contents($private.'/app-config.php','<?php return [];');
chmod($private.'/app-config.php',0600);
$pdo=new BootstrapGateFixturePDO();
$target=str_repeat('a',40);
$digest=hash('sha256','synthetic exact Bootstrap Preview approval');
try{
    $clean=withBootstrapPreviewAdmission($pdo,$home,$private,static fn():array=>bootstrapPreview($pdo,$home));
    gateCheck(($clean['baseline']??null)==='BOOTSTRAP','Pre-install Preview without a gate failed');
    $context=bootstrapMaintenanceGate($pdo,$home,$private,$target,$digest);
    $gate=$context['gate'];
    $root=$context['root'];
    gateCheck(is_dir($root)&&(fileperms($root)&0777)===0700,'Private gate root not provisioned');
    $runtime=['applicationId'=>'myvocaldiary','maintenanceGateRoot'=>$root];
    gateCheck(\MyVocalDiary\RuntimeAdmission::withRuntime($runtime,static fn()=>true)===true,'Initial runtime admission failed');
    gateCheck(withBootstrapPreviewAdmission($pdo,$home,$private,static fn():array=>bootstrapPreview($pdo,$home))===$clean,'Open-gate Bootstrap Preview failed');

    gateReject(fn()=>$gate->withMaintenance($context['operationId'],'ddl',$digest,static function():void{
        throw new RuntimeException('synthetic interrupted Bootstrap DDL');
    }),'synthetic interrupted Bootstrap DDL');
    gateReject(fn()=>\MyVocalDiary\RuntimeAdmission::withRuntime($runtime,static fn()=>true),'Maintenance gate closed');
    gateReject(fn()=>withBootstrapPreviewAdmission($pdo,$home,$private,static fn()=>bootstrapPreview($pdo,$home)),'Maintenance gate closed');

    // Re-entering Bootstrap Apply must not silently reopen a gate left closed by a crash.
    $again=bootstrapMaintenanceGate($pdo,$home,$private,$target,$digest);
    gateReject(fn()=>\MyVocalDiary\RuntimeAdmission::withRuntime($runtime,static fn()=>true),'Maintenance gate closed');
    gateReject(fn()=>$again['gate']->withMaintenance($context['operationId'],'ddl',$digest,static fn()=>true),'Maintenance gate closed');

    $gate->withRecovery($context['operationId'],$digest,static fn()=>true);
    $gate->reopen($context['operationId'],$digest,static fn(array $state):bool=>($state['purpose']??null)==='ddl');
    gateCheck(\MyVocalDiary\RuntimeAdmission::withRuntime($runtime,static fn()=>true)===true,'Explicit recovery did not restore runtime');
    gateCheck(withBootstrapPreviewAdmission($pdo,$home,$private,static fn():array=>bootstrapPreview($pdo,$home))===$clean,'Recovered-gate Bootstrap Preview failed');

    // Missing state is corruption, not permission to re-provision or open admission.
    $prefix=$root.'/maintenance-'.hash('sha256','myvocaldiary');
    unlink($prefix.'.state');
    gateReject(fn()=>\MyVocalDiary\RuntimeAdmission::withRuntime($runtime,static fn()=>true),'Unsafe maintenance file');
    gateReject(fn()=>bootstrapMaintenanceGate($pdo,$home,$private,$target,$digest),'Incomplete maintenance gate');
    echo "BOOTSTRAP_MAINTENANCE_GATE_TEST_OK\n";
}finally{
    $gateRoot=$private.'/maintenance-gate';
    if(is_dir($gateRoot)){
        foreach(glob($gateRoot.'/*')?:[] as $path){if(is_file($path)||is_link($path))unlink($path);}
        rmdir($gateRoot);
    }
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($home,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $entry){if($entry->isDir())rmdir($entry->getPathname());else unlink($entry->getPathname());}
    rmdir($home);
}
