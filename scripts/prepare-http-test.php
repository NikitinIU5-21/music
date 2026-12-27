<?php
declare(strict_types=1);
if(getenv('CI')!=='true'||getenv('MVD_SYNTHETIC_TEST_ONLY')!=='yes')throw new RuntimeException('CI only');
require __DIR__.'/../vendor/autoload.php';
$dir=getenv('MVD_TEST_DELIVERY_DIR');
if(!$dir||!is_dir($dir))throw new RuntimeException('Missing private test directory');
umask(0077);
$keys=[];
foreach(['rateLimitKey','contactCodeKey','contactLookupKey','contactEncryptionKey','telegramNotificationCodeKey','telegramNotificationLookupKey','telegramNotificationEncryptionKey','telegramWebhookSecret'] as $key)$keys[$key]=bin2hex(random_bytes(32));
$keys['telegramBotId']='123456';
$keys['telegramBotUsername']='SyntheticTestBot';
$keys['telegramNotificationKeyId']='http-test-notification';
$keys['dummyPasswordHash']=password_hash('synthetic-dummy',PASSWORD_ARGON2ID,['memory_cost'=>65536,'time_cost'=>3,'threads'=>1]);
file_put_contents($dir.'/keys.json',json_encode($keys,JSON_THROW_ON_ERROR));
$config=require __DIR__.'/http-test-config.php';
$pdo=\MyVocalDiary\Database::connect($config['database']);
if($pdo->query('SELECT DATABASE()')->fetchColumn()!=='myvocaldiary_test')throw new RuntimeException('Wrong database');
$registry=new \SharedPlatform\Consent\DocumentRegistry($pdo,'myvocaldiary');
foreach(['terms'=>'synthetic terms v2','personal_data_consent'=>'synthetic consent','privacy'=>'synthetic privacy','cookies'=>'synthetic cookies'] as $type=>$bytes){
    $version=$type==='terms'?'test-v2':'test-v1';
    $path=$dir.'/legal/'.$type;
    if(!is_dir($path))mkdir($path,0700,true);
    file_put_contents($path.'/'.$version.'.txt',$bytes);
    $registry->publish($type,$version,hash('sha256',$bytes),in_array($type,['terms','personal_data_consent'],true));
}

$root=$config['maintenanceGateRoot'];
if(!mkdir($root,0700))throw new RuntimeException('Cannot create synthetic gate root');
$id=str_repeat('1',32);
$digest=hash('sha256','synthetic gate initialization');
$gate=new \SharedPlatform\MaintenanceBarrier\FilesystemMaintenanceGate($root,'myvocaldiary',
    static fn(array $approval):bool=>$approval['operationId']===$id&&$approval['approvalDigest']===$digest&&in_array($approval['action'],['maintenance.gate.provision','maintenance.gate.reopen'],true));
$gate->provision($id,$digest);
$gate->reopen($id,$digest,static fn(array $state):bool=>$pdo->query('SELECT DATABASE()')->fetchColumn()==='myvocaldiary_test' && count($registry->current())===4);
