<?php
declare(strict_types=1);
if(getenv('CI')!=='true'||getenv('MVD_SYNTHETIC_TEST_ONLY')!=='yes')throw new RuntimeException('CI only');
$dir=getenv('MVD_TEST_DELIVERY_DIR');
$origin=getenv('MVD_TEST_ORIGIN');
$dsn=getenv('TEST_MYSQL_DSN');
if(!$dir||!is_dir($dir)||$origin!=='https://localhost:8443'||!str_contains($dsn,'dbname=myvocaldiary_test;'))throw new RuntimeException('Invalid test environment');
$keys=json_decode(file_get_contents($dir.'/keys.json'),true,512,JSON_THROW_ON_ERROR);
return array_merge($keys,[
'applicationId'=>'myvocaldiary','registrationEnabled'=>true,'legalDocumentsPublished'=>true,
'emailLinkEnabled'=>is_file($dir.'/enable-email-link'),
'deliverProfileEmail'=>static function(string $to,string $proof)use($dir):bool{
    if(!in_array($to,['profile-change@example.test','profile-replaced@example.test'],true))return false;
    return file_put_contents($dir.'/profile-email.json',json_encode(['proof'=>$proof],JSON_THROW_ON_ERROR),LOCK_EX)!==false;
},
'deliverRegistrationEmail'=>static function(array $message)use($dir,$origin):bool{
    if(!str_ends_with($message['destination'],'@example.test'))return false;
    $link=\MyVocalDiary\RegistrationEmailDelivery::link($origin,$message);
    return file_put_contents($dir.'/email-link.json',json_encode(['link'=>$link,'claimId'=>$message['claimId'],'credential'=>$message['credential'],'proof'=>$message['code']],JSON_THROW_ON_ERROR),LOCK_EX)!==false;
},
'emailDeliveryEnabled'=>!is_file($dir.'/disable-delivery'),'telegramEnabled'=>!is_file($dir.'/disable-delivery'),
'liveRegistrationUi'=>true,'origin'=>$origin,'legalDocumentDirectory'=>$dir.'/legal',
'database'=>['dsn'=>$dsn,'user'=>getenv('TEST_MYSQL_USER'),'password'=>getenv('TEST_MYSQL_PASSWORD')],
'contactKeyId'=>'test-key','passwordResetUrl'=>$origin.'/',
'deliverContactCode'=>static function(array $message)use($dir):bool{
$channel=$message['channel'];$destination=$message['destination'];$code=$message['code'];
if($channel!=='email'||!str_ends_with($destination,'@example.test'))return false;
return file_put_contents($dir.'/contact.json',json_encode(['code'=>$code],JSON_THROW_ON_ERROR),LOCK_EX)!==false;
},
'deliverPasswordReset'=>static function(array $message)use($dir):bool{
parse_str((string)parse_url($message['resetUrl'],PHP_URL_QUERY),$query);
return file_put_contents($dir.'/reset.json',json_encode(['token'=>$query['token']],JSON_THROW_ON_ERROR),LOCK_EX)!==false;
}
]);
