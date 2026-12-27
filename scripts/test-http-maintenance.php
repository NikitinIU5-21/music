<?php
declare(strict_types=1);
// Synthetic CI only. Never invoke against an installed application.
if(PHP_SAPI!=='cli'||getenv('CI')!=='true'||getenv('MVD_SYNTHETIC_TEST_ONLY')!=='yes')throw new RuntimeException('CI only');
require __DIR__.'/../vendor/autoload.php';
$config=require __DIR__.'/http-test-config.php';
$id=str_repeat('2',32);
$digest=hash('sha256','synthetic isolated DDL failure and recovery');
$gate=new \SharedPlatform\MaintenanceBarrier\FilesystemMaintenanceGate($config['maintenanceGateRoot'],'myvocaldiary',
    static fn(array $a):bool=>$a['operationId']===$id&&$a['approvalDigest']===$digest&&$a['purpose']==='ddl'&&in_array($a['action'],['maintenance.gate.begin','maintenance.gate.recover','maintenance.gate.reopen'],true));
$mode=$argv[1]??'';
$connect=static function()use($config):PDO{
    $pdo=\MyVocalDiary\Database::connect($config['database']);
    if($pdo->query('SELECT DATABASE()')->fetchColumn()!=='myvocaldiary_test')throw new RuntimeException('Wrong database');
    return $pdo;
};
$count=static fn(PDO $pdo):int=>(int)$pdo->query('SELECT COUNT(*) FROM shared_auth_accounts')->fetchColumn();
$marker=$config['maintenanceGateRoot'].'/fixture-account-count';
if($mode==='close'){
    try{
        $gate->withMaintenance($id,'ddl',$digest,static function()use($connect,$count,$marker):void{
            $pdo=$connect();
            if(file_put_contents($marker,(string)$count($pdo),LOCK_EX)===false)throw new RuntimeException('Fixture unavailable');
            $pdo->exec('CREATE TABLE mvd_gate_test_fixture (id INT PRIMARY KEY) ENGINE=InnoDB');
            throw new LogicException('Synthetic interrupted DDL');
        });
        throw new RuntimeException('Expected synthetic failure');
    }catch(LogicException $e){if($e->getMessage()!=='Synthetic interrupted DDL')throw $e;}
    echo "Interrupted DDL left gate closed\n";
}elseif($mode==='recover'){
    $gate->withRecovery($id,$digest,static function()use($connect):void{
        $connect()->exec('DROP TABLE mvd_gate_test_fixture');
    });
    try{$gate->reopen($id,$digest,static fn(array $state):bool=>false);throw new LogicException('Unverified reopening succeeded');}
    catch(RuntimeException $e){if($e->getMessage()!=='Maintenance verification failed')throw $e;}
    echo "Unverified reopening rejected\n";
}elseif($mode==='reopen'){
    $gate->reopen($id,$digest,static function(array $state)use($connect,$count,$marker):bool{
        $pdo=$connect();
        $q=$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='mvd_gate_test_fixture'");
        return (int)$q->fetchColumn()===0 && (string)$count($pdo)===file_get_contents($marker);
    });
    echo "Verified gate reopening; account count unchanged\n";
}else throw new RuntimeException('Invalid fixture mode');
