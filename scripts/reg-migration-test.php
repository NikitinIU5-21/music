<?php
declare(strict_types=1);
require __DIR__.'/reg-migration-executor.php';
if (PHP_SAPI!=='cli'||getenv('CI') !== 'true' || getenv('MVD_SYNTHETIC_TEST_ONLY') !== 'yes') exit(1);
require __DIR__.'/../vendor/autoload.php';
use SharedPlatform\MaintenanceBarrier\FilesystemMaintenanceGate;
$connect=static fn():PDO=>new PDO('mysql:host=127.0.0.1;port=3306;dbname=myvocaldiary_test;charset=utf8mb4','mvd_fixture','fixture-only-password',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo=$connect();
$root=dirname(__DIR__);
function check(bool $ok):void { if (!$ok) throw new RuntimeException('Assertion failed'); }
function rejected(callable $fn,?string $message=null):void {
    try { $fn(); } catch (RuntimeException $e) { if($message!==null && $e->getMessage()!==$message)throw $e; return; }
    throw new LogicException('Expected rejection');
}
$plan=migrationPlan($root);
check(count($plan)===17);
$digest=fixtureMigrationDigest($plan);
$init=str_repeat('1',32);
$initDigest=hash('sha256','synthetic migration gate initialization');
$ids=array_map(static fn(string $v):string=>str_repeat($v,32),['2','3','4','5','6']);
$gateRoot=sys_get_temp_dir().'/mvd-migration-gate-'.bin2hex(random_bytes(16));
check(mkdir($gateRoot,0700));
register_shutdown_function(static function()use($gateRoot):void {
    foreach(glob($gateRoot.'/*')?:[] as $file)unlink($file);
    rmdir($gateRoot);
});
$gate=new FilesystemMaintenanceGate($gateRoot,'myvocaldiary',static function(array $a)use($init,$initDigest,$ids,$digest):bool{
    if($a['applicationId']!=='myvocaldiary')return false;
    if($a['operationId']===$init)return $a['approvalDigest']===$initDigest&&$a['purpose']==='initialize'&&in_array($a['action'],['maintenance.gate.provision','maintenance.gate.reopen'],true);
    return in_array($a['operationId'],$ids,true)&&$a['approvalDigest']===$digest&&$a['purpose']==='ddl'&&in_array($a['action'],['maintenance.gate.begin','maintenance.gate.recover','maintenance.gate.reopen'],true);
});
$runtime=['applicationId'=>'myvocaldiary','maintenanceGateRoot'=>$gateRoot];
$denied=static fn()=>rejected(static fn()=>\MyVocalDiary\RuntimeAdmission::withRuntime($runtime,static function():void{throw new LogicException('Unexpected runtime admission');}));
$open=static fn():bool=>\MyVocalDiary\RuntimeAdmission::withRuntime($runtime,static fn():bool=>true);
$empty=static fn(array $state):bool=>$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)===[];
$verified=static function(array $state)use($pdo,$plan):bool{
    $history=inspectMigrationJournal($pdo,$plan);
    return !$history['bootstrap']&&$history['pending']===[]&&count($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN))===27;
};
$run=static fn(string $id,string $approval):int=>executeFixtureMigrations($pdo,$root,$gate,$id,$approval,$plan);
$gate->provision($init,$initDigest);
$denied();
$gate->reopen($init,$initDigest,$empty);
check($open());
// Shared runtime lease prevents exclusive migration before any DDL.
$gate->withRuntime(static function()use($run,$ids,$digest):void{
    rejected(static fn()=>$run($ids[0],$digest),'Maintenance gate busy');
});
check($open());
check($empty([]));
rejected(static fn()=>$run($ids[0],str_repeat('0',64)),'Fixture approval mismatch');
check($open());
// Existing MySQL lock is acquired only inside the exclusive gate.
$blocker=$connect();
check((int)$blocker->query("SELECT GET_LOCK('mvd_fixture_migration_v1',0)")->fetchColumn()===1);
try{rejected(static fn()=>$run($ids[0],$digest),'Migration lock unavailable');}
finally{$blocker->query("SELECT RELEASE_LOCK('mvd_fixture_migration_v1')");}
$denied();
check($empty([]));
rejected(static fn()=>$gate->reopen($ids[0],$digest,static fn(array $state):bool=>false),'Maintenance verification failed');
$denied();
$gate->withRecovery($ids[0],$digest,static fn()=>check($empty([])));
$gate->reopen($ids[0],$digest,$empty);
check($open());
echo "Runtime contention and MySQL lock rejection verified\n";
check($run($ids[1],$digest)===count($plan));
$denied();
$gate->reopen($ids[1],$digest,$verified);
check($open());
echo "17 approved migrations applied; verified reopening\n";
check($run($ids[2],$digest)===0);
$denied();
$gate->reopen($ids[2],$digest,$verified);
check($open());
// Inject journal corruption ONLY inside authorized synthetic maintenance.
// An incomplete/tampered journal must block verification until explicit recovery.
foreach([[$ids[3],"UPDATE mvd_deploy_migrations SET status='failed' WHERE sequence_no=1"],[$ids[4],"UPDATE mvd_deploy_migrations SET sha256=REPEAT('0',64) WHERE sequence_no=1"]] as [$id,$sql]){
    $gate->withMaintenance($id,'ddl',$digest,static fn()=>$pdo->exec($sql));
    $denied();
    rejected(static fn()=>$gate->reopen($id,$digest,$verified),'Migration history mismatch or incomplete migration');
    $denied();
    $gate->withRecovery($id,$digest,static function()use($pdo,$plan):void{
        $stmt=$pdo->prepare("UPDATE mvd_deploy_migrations SET status='applied',sha256=? WHERE sequence_no=1");
        $stmt->execute([$plan[0]['sha256']]);
    });
    $gate->reopen($id,$digest,$verified);
    check($open());
}
echo "Failed and tampered journal reopening denied; explicit verified recovery passed\n";
echo "MIGRATION_TEST_OK\n";
