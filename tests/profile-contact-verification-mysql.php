<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use MyVocalDiary\ProfileContactVerification as Verification;
use SharedPlatform\Auth\{PdoAccountStore,ProfileService,PdoTelegramPhoneProofStore};

$pdo=\MyVocalDiary\Database::connect(['dsn'=>getenv('TEST_MYSQL_DSN'),'user'=>getenv('TEST_MYSQL_USER'),'password'=>getenv('TEST_MYSQL_PASSWORD')]);
if($pdo->query('SELECT DATABASE()')->fetchColumn()!=='myvocaldiary_test')throw new RuntimeException('Expected disposable CI database');
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "OK $label\n";}
$app='profile-test-'.bin2hex(random_bytes(6));$subject='student-a';$other='student-b';$now=time();
foreach([$subject,$other] as $id)$pdo->prepare("INSERT INTO shared_auth_accounts(application_id,subject_id,status,created_at,updated_at) VALUES(?,?,'active',?,?)")->execute([$app,$id,$now,$now]);
$lookup=random_bytes(32);$encryption=random_bytes(32);$proofKey=random_bytes(32);
$profiles=new ProfileService(new PdoAccountStore($pdo),$app,'test-key',static fn($id)=>$encryption,$lookup);
$email='contact@example.test';$phone='+12025550123';
$emailId=$profiles->setContact($subject,'email',$email,true);
$phoneId=$profiles->setContact($subject,'phone',$phone,true);
$otherId=$profiles->setContact($other,'email','other@example.test',true);
check(is_string($emailId)&&is_string($phoneId)&&is_string($otherId),'existing unverified contacts seeded');
$sent=[];
$config=['applicationId'=>$app,'contactKeyId'=>'test-key','contactLookupKey'=>bin2hex($lookup),'contactEncryptionKey'=>bin2hex($encryption),
    'rateLimitKey'=>bin2hex(random_bytes(32)),'telegramProofKey'=>bin2hex($proofKey),'telegramBotId'=>'123','telegramBotUsername'=>'SyntheticTestBot',
    'deliverProfileEmail'=>static function(string $to,string $proof)use(&$sent):bool{$sent=[$to,$proof];return true;}];
$verify=Verification::fromConfig($pdo,$config,'email');$binding=hash('sha256','session-a');$s=[];
$r=$verify->issue($s,$subject,$binding,'email','192.0.2.1');
check($r===['issued'=>true,'ttlSeconds'=>600]&&$sent[0]===$email,'email sent to stored contact without returning proof');
$proof=$sent[1];
check(!$verify->finish($s,$other,$binding,'email',$proof,'192.0.2.1'),'other subject denied');
check(!$verify->finish($s,$subject,hash('sha256','other-session'),'email',$proof,'192.0.2.1'),'other session denied');
check(!$verify->finish($s,$subject,$binding,'email',str_repeat('f',64),'192.0.2.1'),'incorrect email proof denied');
$expired=$s;$expired['profileContactChallenge']['expiresAt']=time()-1;
check(!$verify->finish($expired,$subject,$binding,'email',$proof,'192.0.2.1'),'expired proof denied');
check($verify->finish($s,$subject,$binding,'email',$proof,'192.0.2.1'),'email confirmation');
check(!$verify->finish($s,$subject,$binding,'email',$proof,'192.0.2.1'),'email replay denied');
check($profiles->getVerifiedContact('email',$email)['contactId']===$emailId,'original email row verified');
check($profiles->getVerifiedContact('email','other@example.test')===null,'other account unchanged');
$s['profileContactLastIssuedAt']=time()-61;
$verify=Verification::fromConfig($pdo,$config,'phone');
$r=$verify->issue($s,$subject,$binding,'phone','192.0.2.1');
check(str_starts_with($r['url'],'https://t.me/SyntheticTestBot?start='),'Telegram deep link');
check(!$verify->finish($s,$subject,$binding,'phone','', '192.0.2.1'),'Telegram unproved denied');
$store=new PdoTelegramPhoneProofStore($pdo,$app,'123',$proofKey);
$token=$s['profileContactChallenge']['telegramChallenge'];
$u=['message'=>['chat'=>['id'=>12345,'type'=>'private'],'from'=>['id'=>12345,'is_bot'=>false],'contact'=>['user_id'=>12345,'phone_number'=>'12025550123']]];
check($store->claim($token,'12345')&&$store->proveContact($u),'Telegram fixture ownership proved');
check($verify->finish($s,$subject,$binding,'phone','','192.0.2.1'),'Telegram confirmation');
check(!$verify->finish($s,$subject,$binding,'phone','','192.0.2.1'),'Telegram replay denied');
check($profiles->getVerifiedContact('phone',$phone)['contactId']===$phoneId,'original phone row verified');
check(count($profiles->listContacts($subject))===2,'no contact additions or replacements');
echo "PROFILE_CONTACT_VERIFICATION_MYSQL_OK\n";
