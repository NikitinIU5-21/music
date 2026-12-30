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

$resetService=new \SharedPlatform\Auth\PasswordReset(new PdoAccountStore($pdo),$app,900,null,8);
$reset=$resetService->issue($subject,['recoveryAuthorized'=>true]);
check(is_array($reset),'old recovery token issued');
$verify=Verification::fromConfig($pdo,$config,'email');$s=[];
$newEmail='replacement@example.test';
$verify->issue($s,$subject,$binding,'email','192.0.2.2',$newEmail);
$proof=$sent[1];
check($sent[0]===$newEmail&&$profiles->getVerifiedContact('email',$email)!==null&&$profiles->getVerifiedContact('email',$newEmail)===null,'old email remains until ownership proof');
check(!$verify->finish($s,$subject,$binding,'email','wrong','192.0.2.2'),'invalid replacement proof rejected');
check($verify->finish($s,$subject,$binding,'email',$proof,'192.0.2.2'),'email replacement committed');
check($profiles->getVerifiedContact('email',$email)===null&&$profiles->getVerifiedContact('email',$newEmail)['subjectId']===$subject,'new email replaces only old email');
check($profiles->getVerifiedContact('phone',$phone)['contactId']===$phoneId,'phone unchanged by email change');
check(!$resetService->redeem(['token'=>$reset['token'],'newPassword'=>'Synthetic-new-password'])['reset'],'old recovery token invalidated');
check(!$verify->finish($s,$subject,$binding,'email',$proof,'192.0.2.2'),'replacement proof is single use');

// Add the missing phone without changing the existing email.
$verify=Verification::fromConfig($pdo,$config,'phone');$s=[];
$otherPhone='+12025550124';$otherBinding=hash('sha256','session-b');
$verify->issue($s,$other,$otherBinding,'phone','192.0.2.3',$otherPhone);
$token=$s['profileContactChallenge']['telegramChallenge'];$u['message']['contact']['phone_number']='12025550124';
check($store->claim($token,'12345')&&$store->proveContact($u),'addition Telegram proof');
check($verify->finish($s,$other,$otherBinding,'phone','','192.0.2.3'),'missing phone added');
check($profiles->getVerifiedContact('phone',$otherPhone)['subjectId']===$other,'new phone belongs to correct account');
check(count($profiles->listContacts($other))===2,'addition preserves other channel');

// A verified new number belonging to another account must not displace it.
$s=[];$verify->issue($s,$subject,$binding,'phone','192.0.2.2',$otherPhone);
$st=$s['profileContactChallenge'];
check($store->claim($st['telegramChallenge'],'12345')&&$store->proveContact($u),'conflicting phone proved');
check(!$verify->finish($s,$subject,$binding,'phone','','192.0.2.2'),'conflicting phone rejected');
check($profiles->getVerifiedContact('phone',$phone)['subjectId']===$subject&&$profiles->getVerifiedContact('phone',$otherPhone)['subjectId']===$other,'both old owners preserved');
$pdo->beginTransaction();
check($store->consume($st['telegramChallenge'],$st['telegramBinding'],$otherPhone,'profile_change')==='12345','failed replacement rolls back Telegram consumption');
$pdo->rollBack();
$s=[];$newPhone='+12025550125';
$verify->issue($s,$subject,$binding,'phone','192.0.2.2',$newPhone);
$u['message']['contact']['phone_number']='12025550125';
check($store->claim($s['profileContactChallenge']['telegramChallenge'],'12345')&&$store->proveContact($u),'replacement phone proved');
check($verify->finish($s,$subject,$binding,'phone','','192.0.2.2'),'phone replacement committed');
check($profiles->getVerifiedContact('phone',$phone)===null&&$profiles->getVerifiedContact('phone',$newPhone)['subjectId']===$subject,'old phone retired');
check($profiles->getVerifiedContact('email',$newEmail)['subjectId']===$subject,'email unchanged by phone change');

// Stale snapshots and active lookup rotation fail closed.
$c='student-c';$pdo->prepare("INSERT INTO shared_auth_accounts(application_id,subject_id,status,created_at,updated_at) VALUES(?,?,'active',?,?)")->execute([$app,$c,$now,$now]);
$oldC=$profiles->setContact($c,'email','stale@example.test',true);
$verify=Verification::fromConfig($pdo,$config,'email');$s=[];$cb=hash('sha256','session-c');
$verify->issue($s,$c,$cb,'email','192.0.2.4','candidate@example.test');$p=$sent[1];
$profiles->setContact($c,'email','stale@example.test',false);
check(!$verify->finish($s,$c,$cb,'email',$p,'192.0.2.4'),'stale snapshot rejected');
check(count($profiles->listContacts($c))===1&&$profiles->listContacts($c)[0]['contactId']===$oldC,'stale replacement preserves current row');
$s=[];$verify->issue($s,$c,$cb,'email','192.0.2.4','candidate@example.test');$p=$sent[1];
$pdo->prepare('INSERT INTO shared_auth_contact_lookup_campaigns(application_id,source_tag,target_tag) VALUES(?,?,?)')->execute([$app,str_repeat('a',64),str_repeat('b',64)]);
check(!$verify->finish($s,$c,$cb,'email',$p,'192.0.2.4'),'lookup campaign blocks replacement');
$pdo->prepare('DELETE FROM shared_auth_contact_lookup_campaigns WHERE application_id=?')->execute([$app]);
check($verify->finish($s,$c,$cb,'email',$p,'192.0.2.4'),'proof remains usable after blocked transaction');
echo "PROFILE_CONTACT_REPLACEMENT_MYSQL_OK\n";
