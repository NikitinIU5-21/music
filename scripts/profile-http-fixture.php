<?php
declare(strict_types=1);
if(getenv('CI')!=='true'||getenv('MVD_SYNTHETIC_TEST_ONLY')!=='yes')throw new RuntimeException('CI only');
require __DIR__.'/../vendor/autoload.php';
$config=require __DIR__.'/http-test-config.php';
$pdo=\MyVocalDiary\Database::connect($config['database']);
if($pdo->query('SELECT DATABASE()')->fetchColumn()!=='myvocaldiary_test')throw new RuntimeException('Wrong database');
if($argc!==3)throw new RuntimeException('Invalid fixture');
$app=$config['applicationId'];
if($argv[1]==='seed'){
    $email=$argv[2];
    if(!str_ends_with($email,'@example.test'))throw new RuntimeException('Synthetic address required');
    $profiles=new \SharedPlatform\Auth\ProfileService(new \SharedPlatform\Auth\PdoAccountStore($pdo),$app,$config['contactKeyId'],static fn($id)=>hex2bin($config['contactEncryptionKey']),hex2bin($config['contactLookupKey']));
    $owner=$profiles->getVerifiedContact('email',$email);
    if($owner===null)throw new RuntimeException('Missing synthetic account');
    if($profiles->setContact($owner['subjectId'],'email','profile-change@example.test',true)===null||
        $profiles->setContact($owner['subjectId'],'phone','+12025550123',true)===null)throw new RuntimeException('Contact fixture failed');
}elseif(in_array($argv[1],['prove','prove-replacement'],true)){
    $url=$argv[2];
    if(!preg_match('~\Ahttps://t\.me/SyntheticTestBot\?start=([a-f0-9]{64})\z~D',$url,$m))throw new RuntimeException('Unexpected synthetic bot link');
    $store=new \SharedPlatform\Auth\PdoTelegramPhoneProofStore($pdo,$app,$config['telegramBotId'],hex2bin($config['telegramProofKey']));
    $update=['message'=>['chat'=>['id'=>12345,'type'=>'private'],'from'=>['id'=>12345,'is_bot'=>false],'contact'=>['user_id'=>12345,'phone_number'=>$argv[1]==='prove'?'12025550123':'12025550129']]];
    if(!$store->claim($m[1],'12345')||!$store->proveContact($update))throw new RuntimeException('Synthetic Telegram proof failed');
}else throw new RuntimeException('Invalid fixture action');
