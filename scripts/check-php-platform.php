<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
$pdo=\MyVocalDiary\Database::connect([
    'dsn'=>getenv('TEST_MYSQL_DSN'),'user'=>getenv('TEST_MYSQL_USER'),'password'=>getenv('TEST_MYSQL_PASSWORD')
]);
if($pdo->query('SELECT DATABASE()')->fetchColumn()!=='myvocaldiary_test')throw new RuntimeException('Expected isolated test database');
$root=__DIR__.'/../vendor/nikitiniu5-21/shared-platform/database/mysql/';
foreach(['001_sessions.sql','002_accounts_profiles.sql','007_request_security.sql','010_account_lifecycle.sql','015_auth_holds.sql','016_deletion_orchestrator.sql','018_contact_lookup_staging.sql','019_contact_lookup_active.sql','020_contact_lookup_consolidation.sql','021_contact_lookup_repeat.sql','034_registration_claims.sql','035_registration_onboarding_sessions.sql','036_consent.sql','037_telegram_phone_proof.sql','004_telegram_links.sql','022_bot_lookup_rotation.sql'] as $file){
    $sql=file_get_contents($root.$file);
    if($sql===false)throw new RuntimeException('Missing migration '.$file);
    $pdo->exec($sql);
}
$store=new \SharedPlatform\Auth\PdoAccountStore($pdo);
$service=new \SharedPlatform\Auth\DeferredRegistration($store,'myvocaldiary',['mode'=>'open','allowAdminCreation'=>false],8);
$result=$service->begin(['displayName'=>'Synthetic student','password'=>'test-passphrase']);
if(!$result['created']||$result['scope']!=='onboarding')throw new RuntimeException('Registration failed');
$session=(new \SharedPlatform\Auth\PdoOnboardingSessionStore($pdo))->resolve('myvocaldiary',$result['token']);
if($session['subjectId']!==$result['subjectId'])throw new RuntimeException('Session mismatch');
echo "PHP/MySQL platform smoke passed\n";

$pdo->exec(file_get_contents(__DIR__.'/../database/mysql/001_registration_profile.sql'));
$pdo->exec(file_get_contents(__DIR__.'/../database/mysql/002_teacher_students.sql'));
$pdo->exec(file_get_contents(__DIR__.'/../database/mysql/003_teacher_lessons.sql'));
$pdo->exec(file_get_contents(__DIR__.'/../database/mysql/004_student_connections.sql'));
$pdo->exec(file_get_contents(__DIR__.'/../database/mysql/005_teacher_week.sql'));
$pdo->exec(file_get_contents(__DIR__.'/../database/mysql/006_teacher_exceptions.sql'));
$pdo->exec(file_get_contents(__DIR__.'/../database/mysql/007_booking_status.sql'));
$documents=['terms'=>['version'=>'test-v1','digest'=>hash('sha256','synthetic terms')],
    'personal_data_consent'=>['version'=>'test-v1','digest'=>hash('sha256','synthetic consent')]];
$choices=['terms'=>['accepted'=>true,'version'=>'test-v1'],'personal_data_consent'=>['accepted'=>true,'version'=>'test-v1']];


$registry=new \SharedPlatform\Consent\DocumentRegistry($pdo,'myvocaldiary');
foreach($documents as $type=>$doc)$registry->publish($type,$doc['version'],$doc['digest'],true);
$testRateLimitKey=bin2hex(random_bytes(32));
$testContactLookupKey=bin2hex(random_bytes(32));
$testContactEncryptionKey=bin2hex(random_bytes(32));
$testContactKeyId='test-key';
$product=new \MyVocalDiary\RegistrationService($service,$testContactKeyId,hex2bin($testContactEncryptionKey),hex2bin($testContactLookupKey));
$input=['displayName'=>'Synthetic teacher','contact'=>'seed-'.bin2hex(random_bytes(6)).'@example.test','password'=>'test-passphrase','passwordRepeat'=>'test-passphrase','role'=>'teacher','consents'=>$choices];
$newRegistrationInput=static function(array $input):array{$input['contact']='synthetic-'.bin2hex(random_bytes(8)).'@example.test';return $input;};
$registered=$product->begin($newRegistrationInput($input),'synthetic-source');
if(!$registered['created'])throw new RuntimeException('Product registration failed');
$check=$pdo->prepare('SELECT requested_role FROM mvd_registration_profiles WHERE application_id=? AND subject_id=?');
$check->execute(['myvocaldiary',$registered['subjectId']]);
if($check->fetchColumn()!=='teacher')throw new RuntimeException('Role mismatch');
// Student cards are application- and teacher-scoped. Synthetic IDs only.
$students=new \MyVocalDiary\TeacherStudents($pdo,'myvocaldiary',$registered['subjectId'],$testContactEncryptionKey);
$other=new \MyVocalDiary\TeacherStudents($pdo,'myvocaldiary','unrelated-teacher');
if(!$students->isTeacher()||$other->isTeacher()||$students->list()!==[])throw new RuntimeException('Teacher card scope mismatch');
$studentId=$students->create('Анна','Иванова');
$cards=$students->list();
if(count($cards)!==1||$cards[0]!==['id'=>$studentId,'firstName'=>'Анна','lastName'=>'Иванова','active'=>true,'phone'=>'','email'=>'','note'=>'','connected'=>false,'invitationExpiresAt'=>null,'invitationStatus'=>'none'])throw new RuntimeException('Student card mismatch');
if($other->list()!==[]||$other->setActive($studentId,false))throw new RuntimeException('Cross-teacher access');
$otherApp=new \MyVocalDiary\TeacherStudents($pdo,'outside-app',$registered['subjectId']);
if($otherApp->list()!==[]||$otherApp->setActive($studentId,false))throw new RuntimeException('Cross-application access');
if(!$students->setActive($studentId,false)||$students->list()[0]['active']!==false||
   !$students->setActive($studentId,true)||$students->list()[0]['active']!==true)throw new RuntimeException('Student activation mismatch');
try{$students->create('','Иванова');throw new RuntimeException('Invalid name accepted');}catch(\InvalidArgumentException $expected){}
echo "STUDENT_CARDS_TEST_OK\n";

$calendar=new \MyVocalDiary\TeacherCalendar($pdo,'myvocaldiary',$registered['subjectId']);
$foreignCalendar=new \MyVocalDiary\TeacherCalendar($pdo,'myvocaldiary','unrelated-teacher');
$week=['days'=>array_fill(0,7,[]),'duration'=>45,'horizon'=>14];
$week['days'][0]=[['start'=>'10:00','end'=>'12:00','type'=>'available']];
if($calendar->saveTypicalWeek($week)!==$week||$calendar->typicalWeek()!==$week)throw new RuntimeException('Weekly schedule persistence failed');
try{$foreignCalendar->saveTypicalWeek($week);throw new RuntimeException('Foreign teacher schedule accepted');}catch(DomainException $e){if($e->getMessage()!=='teacher_required')throw $e;}
echo "TEACHER_WEEK_PERSISTENCE_OK\n";
$day=\MyVocalDiary\TeacherCalendar::now()->modify('+14 days')->format('Y-m-d');
if($calendar->list($day)['lessons']!==[])throw new RuntimeException('Calendar not empty');
$lesson=$calendar->create($studentId,$day,'10:00',60);
$next=$calendar->create($studentId,$day,'11:00',45);
$assertDomain=static function(callable $fn,string $code):void{
    try{$fn();}catch(\DomainException $e){if($e->getMessage()===$code)return;throw $e;}
    throw new RuntimeException('Expected calendar rejection');
};
$assertDomain(fn()=>$calendar->create($studentId,$day,'10:30',45),'lesson_overlap');
$assertDomain(fn()=>$calendar->create($studentId,$day,'09:30',90),'lesson_overlap');
$assertDomain(fn()=>$calendar->create(str_repeat('a',32),$day,'12:00',45),'student_not_found');
$assertDomain(fn()=>$foreignCalendar->create($studentId,$day,'12:00',45),'teacher_required');
foreach([['2027-02-30','10:00',60],[$day,'24:00',60],[$day,'23:30',90],[$day,'12:00',30]] as [$date,$time,$duration]){
    try{$calendar->create($studentId,$date,$time,$duration);throw new RuntimeException('Invalid lesson accepted');}
    catch(\InvalidArgumentException $expected){}
}
$reloaded=(new \MyVocalDiary\TeacherCalendar($pdo,'myvocaldiary',$registered['subjectId']))->list($day)['lessons'];
if(count($reloaded)!==2||$reloaded[0]['id']!==$lesson||$reloaded[0]['studentName']!=='Анна Иванова'||$reloaded[1]['id']!==$next||$foreignCalendar->list($day)['lessons']!==[])throw new RuntimeException('Calendar persistence or scope mismatch');
$students->setActive($studentId,false);
$assertDomain(fn()=>$calendar->create($studentId,$day,'13:00',60),'student_not_found');
if(array_column($calendar->list($day)['lessons'],'status')!==['cancelled','cancelled'])throw new RuntimeException('Future cancellation failed');
$students->setActive($studentId,true);
$calendar->create($studentId,$day,'10:00',60);
if(count($calendar->list($day)['lessons'])!==3)throw new RuntimeException('Cancelled lesson still blocks schedule');
echo "TEACHER_CALENDAR_TEST_OK\n";

// Invitations, update, reissue/revoke, expiry, ownership, no duplicate and ID confirmation.
$recipient=$product->begin($newRegistrationInput(array_replace($input,['role'=>'student'])),'synthetic-source')['subjectId'];
$recipient2=$product->begin($newRegistrationInput(array_replace($input,['role'=>'student'])),'synthetic-source')['subjectId'];
$issuer=new \MyVocalDiary\StudentConnections($pdo,'myvocaldiary',$registered['subjectId']);
$receiver=new \MyVocalDiary\StudentConnections($pdo,'myvocaldiary',$recipient);
$receiver2=new \MyVocalDiary\StudentConnections($pdo,'myvocaldiary',$recipient2);
$foreign=new \MyVocalDiary\StudentConnections($pdo,'myvocaldiary','unrelated-teacher');
if(!$students->update($studentId,'Анна','Петрова','+7 123 456 78 90','fixture@example.test','Тест')||
    $other->update($studentId,'Чужое','Имя','','','')||
    $students->list()[0]['lastName']!=='Петрова'||
    $calendar->list($day)['lessons'][0]['studentName']!=='Анна Петрова')throw new RuntimeException('Student update/scope mismatch');
$raw=$pdo->query("SELECT phone,email,teacher_note FROM mvd_teacher_students WHERE student_id=".$pdo->quote($studentId))->fetch(\PDO::FETCH_ASSOC);
if(str_contains($raw['email'],'fixture@example.test')||str_contains($raw['teacher_note'],'Тест')||$students->list()[0]['email']!=='fixture@example.test')throw new RuntimeException('Student contact encryption mismatch');
$assertDomain(fn()=>$foreign->issue($studentId),'student_not_found');
$first=$issuer->issue($studentId);
if($first['expiresAt']<time()+604795||!preg_match('/^[a-f0-9]{24}$/D',$first['code']))throw new RuntimeException('Invalid invitation');
$second=$issuer->issue($studentId);
$assertDomain(fn()=>$receiver->preview($first['code']),'invitation_unavailable');
$issuer->revoke($studentId);
$assertDomain(fn()=>$receiver->preview($second['code']),'invitation_unavailable');
$expired=$issuer->issue($studentId);
$pdo->prepare('UPDATE mvd_teacher_students SET invitation_expires_at=? WHERE application_id=? AND student_id=?')->execute([time()-1,'myvocaldiary',$studentId]);
$assertDomain(fn()=>$receiver->accept($expired['code'],null),'invitation_unavailable');
$valid=$issuer->issue($studentId);
if($receiver->preview($valid['code'])['id']!==$studentId)throw new RuntimeException('Wrong invitation card');
$receiver->accept($valid['code'],null);
$assertDomain(fn()=>$receiver2->accept($valid['code'],null),'invitation_unavailable');
if(!$students->list()[0]['connected']||$receiver->connections()['connections'][0]['status']!=='connected')throw new RuntimeException('Connection missing');
$secondCard=$students->create('Другой','Ученик');
$assertDomain(fn()=>$issuer->issue($secondCard,$recipient),'account_already_connected');
$issuer->issue($secondCard,$recipient2);
$assertDomain(fn()=>$receiver->accept(null,$secondCard),'invitation_unavailable');
if($receiver2->connections()['connections'][0]['status']!=='pending')throw new RuntimeException('Targeted invitation missing');
$receiver2->accept(null,$secondCard);
if($receiver2->connections()['connections'][0]['status']!=='connected')throw new RuntimeException('Targeted acceptance missing');
$third=$students->create('Третий','Ученик');$disabled=$issuer->issue($third);
$students->setActive($third,false);$students->setActive($third,true);
$assertDomain(fn()=>$receiver->accept($disabled['code'],null),'invitation_unavailable');
// The student sees only lessons on their own active linked card (including cancellations).
$own=$receiver->lessons($day);
if(count($own['lessons'])!==3||count($own['upcoming'])!==1||$own['lessons'][0]['connectionId']!==$studentId)
    throw new RuntimeException('Student calendar ownership or status mismatch');
if($receiver2->lessons($day)['lessons']!==[]||$foreign->lessons($day)['upcoming']!==[])
    throw new RuntimeException('Foreign student calendar exposed');
$calendar->create($secondCard,$day,'12:00',45);
if(count($receiver->lessons($day)['lessons'])!==3||count($receiver2->lessons($day)['lessons'])!==1)
    throw new RuntimeException('Cross-card lesson exposure');
$students->setActive($studentId,false);
if($receiver->lessons($day)['lessons']!==[]||$receiver->lessons($day)['upcoming']!==[])
    throw new RuntimeException('Disabled connection still exposes lessons');
$students->setActive($studentId,true);
try{$receiver->lessons('2027-02-30');throw new RuntimeException('Invalid student date accepted');}
catch(\InvalidArgumentException $expected){}

$bookingDay=\MyVocalDiary\TeacherCalendar::now()->modify('+2 days')->format('Y-m-d');
$calendar->saveExceptions([['date'=>$bookingDay,'ranges'=>[['start'=>'10:00','end'=>'12:00','type'=>'available']]]]);
$slots=$calendar->availableSlots($bookingDay);
if(!in_array(['date'=>$bookingDay,'time'=>'10:00','duration'=>45],$slots,true))throw new RuntimeException('Expected free slot missing');
$assertDomain(fn()=>$calendar->requestSlot($recipient2,$studentId,$bookingDay,'10:00',45),'student_not_found');
$request=$calendar->requestSlot($recipient,$studentId,$bookingDay,'10:00',45);
if(in_array(['date'=>$bookingDay,'time'=>'10:00','duration'=>45],$calendar->availableSlots($bookingDay),true))throw new RuntimeException('Reserved slot still available');
$assertDomain(fn()=>$calendar->requestSlot($recipient2,$secondCard,$bookingDay,'10:00',45),'slot_unavailable');
if(array_column($receiver->lessons($day)['requests'],'id')!==[$request]||$receiver2->lessons($day)['requests']!==[])throw new RuntimeException('Request scope mismatch');
$calendar->decideRequest($request,false);
if(!in_array(['date'=>$bookingDay,'time'=>'10:00','duration'=>45],$calendar->availableSlots($bookingDay),true))throw new RuntimeException('Declined slot not released');
$request=$calendar->requestSlot($recipient,$studentId,$bookingDay,'10:00',45);
$calendar->saveExceptions([['date'=>$bookingDay,'ranges'=>[]]]);
$assertDomain(fn()=>$calendar->decideRequest($request,true),'slot_unavailable');
$calendar->saveExceptions([['date'=>$bookingDay,'ranges'=>[['start'=>'10:00','end'=>'12:00','type'=>'available']]]]);
$calendar->decideRequest($request,true);
if($calendar->pendingRequests()!==[]||!in_array($request,array_column($receiver->lessons($bookingDay)['upcoming'],'id'),true))throw new RuntimeException('Confirmation failed');
$calendar->cancel($request);
$calendar->saveExceptions([]);
echo "STUDENT_BOOKING_TEST_OK\n";

echo "STUDENT_CABINET_TEST_OK\n";
echo "STUDENT_CONNECTIONS_TEST_OK\n";


$platformConsents=(new \SharedPlatform\Consent\ConsentService($pdo,'myvocaldiary'))->status($registered['subjectId']);
if(count($platformConsents)!==2)throw new RuntimeException('Missing platform consents');
foreach($platformConsents as $consent)if(!$consent['current_accepted'])throw new RuntimeException('Platform consent mismatch');
$before=(int)$pdo->query('SELECT COUNT(*) FROM shared_auth_accounts')->fetchColumn();
foreach([['role'=>'invalid'],['passwordRepeat'=>'different'],['consents'=>[]]] as $override){
    try{$product->begin(array_replace($input,$override),'synthetic-source');throw new RuntimeException('Invalid registration accepted');}
    catch(\InvalidArgumentException $expected){}
}
if((int)$pdo->query('SELECT COUNT(*) FROM shared_auth_accounts')->fetchColumn()!==$before)throw new RuntimeException('Invalid registration created account');
echo "Integrated product registration passed\n";

$origin='https://test.example.test';
$csrf=bin2hex(random_bytes(32));
$server=['REQUEST_METHOD'=>'POST','HTTP_ORIGIN'=>$origin,'CONTENT_TYPE'=>'application/json','HTTP_X_CSRF_TOKEN'=>$csrf,'REMOTE_ADDR'=>'192.0.2.1'];
$body=json_encode($input,JSON_THROW_ON_ERROR);
$parsed=\MyVocalDiary\RegistrationRequest::parse($server,$body,$origin,$csrf);
if($parsed['input']!==$input||$parsed['source']!=='192.0.2.1')throw new RuntimeException('Request mismatch');
foreach([['HTTP_ORIGIN'=>'https://other.example.test'],['HTTP_X_CSRF_TOKEN'=>'wrong'],['REQUEST_METHOD'=>'GET'],['CONTENT_TYPE'=>'text/plain'],['REMOTE_ADDR'=>'invalid']] as $override){
    try{\MyVocalDiary\RegistrationRequest::parse(array_replace($server,$override),$body,$origin,$csrf);throw new RuntimeException('Unsafe request accepted');}
    catch(\InvalidArgumentException $expected){}
}
try{\MyVocalDiary\RegistrationRequest::parse($server,str_repeat('x',16385),$origin,$csrf);throw new RuntimeException('Oversized request accepted');}
catch(\InvalidArgumentException $expected){}
echo "Registration request security passed\n";

$accountSessions=new \MyVocalDiary\AccountSession($pdo,'myvocaldiary');
$browserSession=['onboardingToken'=>$registered['token']];
if($accountSessions->scope([])!=='guest')throw new RuntimeException('Guest scope mismatch');
if($accountSessions->scope($browserSession)!=='onboarding')throw new RuntimeException('Onboarding scope mismatch');
$accountSessions->revoke($browserSession);
if($accountSessions->scope($browserSession)!=='guest')throw new RuntimeException('Onboarding logout did not revoke session');
echo "Onboarding session lifecycle passed\n";

$config=['applicationId'=>'myvocaldiary','registrationEnabled'=>true,
'database'=>['dsn'=>getenv('TEST_MYSQL_DSN'),'user'=>getenv('TEST_MYSQL_USER'),'password'=>getenv('TEST_MYSQL_PASSWORD')],
'rateLimitKey'=>$testRateLimitKey,'contactCodeKey'=>bin2hex(random_bytes(32)),
'contactLookupKey'=>$testContactLookupKey,'contactEncryptionKey'=>$testContactEncryptionKey,
'contactKeyId'=>$testContactKeyId,'dummyPasswordHash'=>password_hash('synthetic-dummy',PASSWORD_ARGON2ID,['memory_cost'=>65536,'time_cost'=>3,'threads'=>1])];
$delivered=null;
$config['deliverContactCode']=static function(...$args)use(&$delivered):bool{$delivered=$args;return true;};
$contacts=\MyVocalDiary\RegistrationBootstrap::contacts($config);
$pendingInput=$newRegistrationInput($input);
$pending=$product->begin($pendingInput,'synthetic-source');
$claim=$contacts->issue($pending['token'],$pendingInput['contact'],'192.0.2.2');
if(!$claim['issued']||$delivered===null)throw new RuntimeException('Contact issue failed');
$code=null;
foreach($delivered as $arg){
    if(is_string($arg)&&preg_match('/^[0-9]{6}$/D',$arg))$code=$arg;
    if(is_array($arg)&&isset($arg['code']))$code=(string)$arg['code'];
}
if($code===null)throw new RuntimeException('Synthetic code not delivered');
$verified=$contacts->confirm($pending['token'],$claim['claimId'],$claim['credential'],$code,'192.0.2.2');
if(!$verified['activated'])throw new RuntimeException('Activation failed');
$activeSession=['authToken'=>$verified['token']];
if($accountSessions->scope($activeSession)!=='authenticated')throw new RuntimeException('Authenticated scope mismatch');
$accountSessions->revoke($activeSession);
if($accountSessions->scope($activeSession)!=='guest')throw new RuntimeException('Authenticated logout failed');
echo "Contact confirmation and authenticated logout passed\n";

$login=\MyVocalDiary\RegistrationBootstrap::login($config);
$bad=$login->login(['contact'=>$pendingInput['contact'],'password'=>'wrong-password'],'192.0.2.3');
if($bad['authenticated'])throw new RuntimeException('Invalid password accepted');
$good=$login->login(['contact'=>' '.strtoupper($pendingInput['contact']).' ','password'=>$input['password']],'192.0.2.3');
if(!$good['authenticated'])throw new RuntimeException('Verified email login failed');
if($accountSessions->scope(['authToken'=>$good['token']])!=='authenticated')throw new RuntimeException('Login session invalid');
$unknown=$login->login(['contact'=>'unknown@example.test','password'=>$input['password']],'192.0.2.3');
if($unknown['authenticated'])throw new RuntimeException('Unknown account authenticated');
echo "Verified email password login passed\n";

$phoneInput=array_replace($input,['contact'=>'+12025550123']);
$phonePending=$product->begin($phoneInput,'synthetic-source');
$pendingPhoneLogin=$login->login(['contact'=>$phoneInput['contact'],'password'=>$input['password']],'192.0.2.4');
if(!($pendingPhoneLogin['onboarding']??false)||($pendingPhoneLogin['scope']??null)!=='onboarding')throw new RuntimeException('Pending phone login failed');
if($accountSessions->scope(['onboardingToken'=>$pendingPhoneLogin['token']])!=='onboarding')throw new RuntimeException('Pending phone session invalid');
$delivered=null;
$phoneClaim=$contacts->issue($phonePending['token'],$phoneInput['contact'],'192.0.2.4');
if(!$phoneClaim['issued']||$delivered===null)throw new RuntimeException('Phone claim failed');
$phoneCode=null;
foreach($delivered as $arg){
    if(is_string($arg)&&preg_match('/^[0-9]{6}$/D',$arg))$phoneCode=$arg;
    if(is_array($arg)&&isset($arg['code']))$phoneCode=(string)$arg['code'];
}
if($phoneCode===null)throw new RuntimeException('Synthetic phone code missing');
$phoneVerified=$contacts->confirm($phonePending['token'],$phoneClaim['claimId'],$phoneClaim['credential'],$phoneCode,'192.0.2.4');
if(!$phoneVerified['activated'])throw new RuntimeException('Phone activation failed');
$phoneLogin=$login->login(['contact'=>'+1 (202) 555-0123','password'=>$input['password']],'192.0.2.4');
if(!$phoneLogin['authenticated'])throw new RuntimeException('Phone login failed');
echo "Verified phone registration and login passed\n";

$resetDelivery=null;
$config['passwordResetUrl']='https://test.example.test/';
$config['deliverPasswordReset']=static function(array $message)use(&$resetDelivery):bool{$resetDelivery=$message;return true;};
$recovery=\MyVocalDiary\RegistrationBootstrap::recovery($config);
$recovery->request(['contact'=>$pendingInput['contact']],'192.0.2.5');
if(!is_array($resetDelivery)||!isset($resetDelivery['resetUrl']))throw new RuntimeException('Reset delivery missing');
parse_str((string)parse_url($resetDelivery['resetUrl'],PHP_URL_QUERY),$query);
$resetInput=['token'=>$query['token']??'','newPassword'=>'new-test-passphrase','passwordRepeat'=>'new-test-passphrase'];
if(!$recovery->redeem($resetInput,'192.0.2.5')['reset'])throw new RuntimeException('Password reset failed');
if($recovery->redeem($resetInput,'192.0.2.5')['reset'])throw new RuntimeException('Reset token reused');
if($accountSessions->scope(['authToken'=>$good['token']])!=='guest')throw new RuntimeException('Old session survived reset');
if($login->login(['contact'=>$pendingInput['contact'],'password'=>$input['password']],'192.0.2.5')['authenticated'])throw new RuntimeException('Old password accepted');
if(!$login->login(['contact'=>$pendingInput['contact'],'password'=>$resetInput['newPassword']],'192.0.2.5')['authenticated'])throw new RuntimeException('New password rejected');
echo "Password recovery lifecycle passed\n";

for($i=0;$i<10;$i++){
    if($login->login(['contact'=>'unknown-'.$i.'@example.test','password'=>'wrong-password'],'192.0.2.90')['authenticated'])throw new RuntimeException('Unknown account authenticated');
}
if($login->login(['contact'=>'+12025550123','password'=>$input['password']],'192.0.2.90')['authenticated'])throw new RuntimeException('Source rate limit bypassed');
$unverifiedInput=array_replace($input,['contact'=>'pending@example.test']);
$unverified=$product->begin($unverifiedInput,'synthetic-source');
$unverifiedClaim=$contacts->issue($unverified['token'],$unverifiedInput['contact'],'192.0.2.91');
if(!$unverifiedClaim['issued'])throw new RuntimeException('Pending claim failed');
if($login->login(['contact'=>'pending@example.test','password'=>$input['password']],'192.0.2.91')['authenticated'])throw new RuntimeException('Unverified contact authenticated');
echo "Login rate limit and unverified contact checks passed\n";

$legalRoot=sys_get_temp_dir().'/mvd-legal-'.bin2hex(random_bytes(12));
mkdir($legalRoot,0700);mkdir($legalRoot.'/terms',0700);
$legalFile=$legalRoot.'/terms/test-v1.txt';
try{
    $legal=new \MyVocalDiary\LegalDocumentStore($legalRoot);
    $bytes='synthetic terms';
    file_put_contents($legalFile,$bytes);
    if($legal->read('terms','test-v1',hash('sha256',$bytes))!==$bytes)throw new LogicException('Document mismatch');
    file_put_contents($legalFile,'changed');
    try{$legal->read('terms','test-v1',hash('sha256',$bytes));throw new LogicException('Changed document accepted');}catch(RuntimeException $expected){}
    unlink($legalFile);
    try{$legal->read('terms','test-v1',hash('sha256',$bytes));throw new LogicException('Missing document accepted');}catch(RuntimeException $expected){}
    try{$legal->read('../terms','test-v1',hash('sha256',$bytes));throw new LogicException('Traversal accepted');}catch(InvalidArgumentException $expected){}
}finally{
    if(is_file($legalFile))unlink($legalFile);
    rmdir($legalRoot.'/terms');rmdir($legalRoot);
}
$registry->publish('terms','test-v2',hash('sha256','synthetic terms v2'),true);
$before=(int)$pdo->query('SELECT COUNT(*) FROM shared_auth_accounts')->fetchColumn();
try{$product->begin($newRegistrationInput($input),'synthetic-source');throw new LogicException('Stale consent accepted');}catch(InvalidArgumentException $expected){}
if((int)$pdo->query('SELECT COUNT(*) FROM shared_auth_accounts')->fetchColumn()!==$before)throw new RuntimeException('Stale consent created account');
echo "Legal document integrity and stale consent rollback passed\n";

$subject=$phonePending['subjectId'];
$secondTeacher=new \MyVocalDiary\TeacherStudents($pdo,'myvocaldiary',$subject);
if(!$secondTeacher->isTeacher()||$secondTeacher->list()!==[]||$secondTeacher->setActive($studentId,false))throw new RuntimeException('Other teacher can access card');
$secondTeacher->create('Мария','Иванова');
// Link the account being erased to an independent teacher card as well.
$issuer->issue($third,$subject);
(new \MyVocalDiary\StudentConnections($pdo,'myvocaldiary',$subject))->accept(null,$third);
$preservedIds=array_column($students->list(),'id');


$scope=['applicationId'=>'myvocaldiary','subjectId'=>$subject,'requestId'=>bin2hex(random_bytes(32))];
$export=\MyVocalDiary\PersonalExport::build($pdo,$config,$subject);
if($export['role']!=='teacher'||count($export['consentHistory'])!==2||$export['auth']['contacts'][0]['value']!=='+12025550123')throw new RuntimeException('Personal export mismatch');
$lifecycle=new \SharedPlatform\Auth\PdoAccountLifecycleStore($pdo);
if($lifecycle->freeze($scope)===null)throw new RuntimeException('Freeze failed');
if($accountSessions->scope(['authToken'=>$phoneLogin['token']])!=='guest')throw new RuntimeException('Frozen session survived');
$denied=new \MyVocalDiary\AccountErasure($pdo,'myvocaldiary',static fn()=>false);
if($denied->run($subject,$scope['requestId']))throw new RuntimeException('Policy bypass');
$worker=new \MyVocalDiary\AccountErasure($pdo,'myvocaldiary',static fn()=>true);
if($worker->run($subject,str_repeat('0',64)))throw new RuntimeException('Wrong request accepted');
if(!$worker->run($subject,$scope['requestId']))throw new RuntimeException('Erasure failed');
$afterErasure=$students->list();
if($secondTeacher->list()!==[]||array_column($afterErasure,'id')!==$preservedIds)throw new RuntimeException('Card erasure scoping failed');
foreach($afterErasure as $card){
    if($card['id']===$third&&$card['connected'])throw new RuntimeException('Erased account remains linked');
    if($card['id']!==$third&&!$card['connected'])throw new RuntimeException('Unrelated connection erased');
}
foreach(['shared_auth_accounts','shared_consent_events','mvd_registration_profiles','shared_auth_contacts','shared_auth_onboarding_sessions'] as $table){
    $q=$pdo->prepare("SELECT COUNT(*) FROM $table WHERE application_id=? AND subject_id=?");
    $q->execute(['myvocaldiary',$subject]);
    if((int)$q->fetchColumn()!==0)throw new RuntimeException('Residual data: '.$table);
}
$check->execute(['myvocaldiary',$registered['subjectId']]);
if($check->fetchColumn()!=='teacher')throw new RuntimeException('Other account affected');
echo "Personal export and account erasure passed\n";

$config['telegramProofKey']=bin2hex(random_bytes(32));
$config['telegramBotId']='123456';
$config['telegramBotUsername']='SyntheticTestBot';
$telegram=\MyVocalDiary\RegistrationBootstrap::telegram($config);
$input['consents']['terms']['version']='test-v2';
$phone='+12025550199';
$telegramInput=array_replace($input,['contact'=>$phone]);
$pendingTelegram=$product->begin($telegramInput,'synthetic-source');
$issued=$telegram->issue($pendingTelegram['token'],$telegramInput['contact'],'192.0.2.111');
if(!$issued||!str_starts_with($issued['url'],'https://t.me/SyntheticTestBot?start='))throw new RuntimeException('Telegram link missing');
if($telegram->finish($pendingTelegram['token'],$issued['challenge'],$phone,'192.0.2.111')['activated'])throw new RuntimeException('Unproved phone activated');
$proof=new \SharedPlatform\Auth\PdoTelegramPhoneProofStore($pdo,'myvocaldiary','123456',hex2bin($config['telegramProofKey']));
if(!$proof->claim($issued['challenge'],'1234567'))throw new RuntimeException('Claim failed');
$update=['message'=>['chat'=>['id'=>1234567,'type'=>'private'],'from'=>['id'=>1234567,'is_bot'=>false],'contact'=>['user_id'=>1234567,'phone_number'=>$phone]]];
if(!$proof->proveContact($update))throw new RuntimeException('Proof failed');
$activated=$telegram->finish($pendingTelegram['token'],$issued['challenge'],$phone,'192.0.2.111');
if(!$activated['activated'])throw new RuntimeException('Telegram activation failed');
if($accountSessions->scope(['authToken'=>$activated['token']])!=='authenticated')throw new RuntimeException('Telegram session missing');
if($telegram->finish($pendingTelegram['token'],$issued['challenge'],$phone,'192.0.2.111')['activated'])throw new RuntimeException('Telegram replay accepted');
echo "Telegram product registration passed\n";

$telegramRecovery=\MyVocalDiary\RegistrationBootstrap::telegramRecovery($config);
$binding=bin2hex(random_bytes(32));
$recoveryClaim=$telegramRecovery->issue($binding,$phone,'192.0.2.112');
if(!$recoveryClaim)throw new RuntimeException('Telegram recovery link missing');
if($telegramRecovery->finish($binding,$recoveryClaim['challenge'],$phone,'192.0.2.112')!==null)throw new RuntimeException('Unproved recovery accepted');
if(!$proof->claim($recoveryClaim['challenge'],'1234567')||!$proof->proveContact($update))throw new RuntimeException('Recovery proof failed');
if($telegramRecovery->finish(str_repeat('0',64),$recoveryClaim['challenge'],$phone,'192.0.2.112')!==null)throw new RuntimeException('Wrong recovery binding accepted');
$reset=$telegramRecovery->finish($binding,$recoveryClaim['challenge'],$phone,'192.0.2.112');
if(!$reset||!isset($reset['token']))throw new RuntimeException('Telegram reset missing');
if($telegramRecovery->finish($binding,$recoveryClaim['challenge'],$phone,'192.0.2.112')!==null)throw new RuntimeException('Recovery replay accepted');
echo "Telegram product recovery passed\n";

$resetService=\MyVocalDiary\RegistrationBootstrap::recovery($config);
$changed=$resetService->redeem(array_replace($resetInput,['token'=>$reset['token'],'newPassword'=>'new-synthetic-passphrase','passwordRepeat'=>'new-synthetic-passphrase']),'192.0.2.113');
if(!$changed['reset'])throw new RuntimeException('Telegram password reset failed');
$loginService=\MyVocalDiary\RegistrationBootstrap::login($config);
if($loginService->login(['contact'=>$phone,'password'=>$input['password']],'192.0.2.113')['authenticated'])throw new RuntimeException('Old password accepted');
if(!$loginService->login(['contact'=>$phone,'password'=>'new-synthetic-passphrase'],'192.0.2.113')['authenticated'])throw new RuntimeException('New password rejected');
echo "Telegram password reset and login passed\n";

$routeToken=bin2hex(random_bytes(32));
$payload=\MyVocalDiary\TelegramStartRouter::notificationPayload($routeToken);
$route=\MyVocalDiary\TelegramStartRouter::route(['message'=>['text'=>'/start '.$payload]]);
if(strlen($payload)>64||$route['channel']!=='notification'||$route['update']['message']['text']!=='/start '.$routeToken)throw new RuntimeException('Notification route failed');
if(\MyVocalDiary\TelegramStartRouter::route(['message'=>['text'=>'/start '.$routeToken]])['channel']!=='phone')throw new RuntimeException('Phone route failed');
if(\MyVocalDiary\TelegramStartRouter::route(['message'=>['text'=>'/start n_invalid']])['channel']!=='ignore')throw new RuntimeException('Invalid route accepted');
echo "Telegram start routing passed\n";

foreach(['telegramNotificationCodeKey','telegramNotificationLookupKey','telegramNotificationEncryptionKey'] as $name)$config[$name]=bin2hex(random_bytes(32));
$config['telegramNotificationKeyId']='notification-test';
$config['telegramWebhookSecret']=bin2hex(random_bytes(32));
$link=\MyVocalDiary\TelegramNotificationLink::fromConfig($config);
$subject=$pendingTelegram['subjectId'];
$context=['subjectId'=>$subject,'sessionVerified'=>true,'reauthenticated'=>true,'sessionBinding'=>bin2hex(random_bytes(32))];
if($link->linked($subject))throw new RuntimeException('Unexpected notification binding');
if($link->begin(array_replace($context,['reauthenticated'=>false]))['issued'])throw new RuntimeException('Unauthenticated link issued');
$issuedLink=$link->begin($context);
if(!$issuedLink['issued'])throw new RuntimeException('Notification link missing');
parse_str(parse_url($issuedLink['url'],PHP_URL_QUERY),$query);
$notificationUpdate=['message'=>['chat'=>['id'=>1234567,'type'=>'private'],'from'=>['id'=>1234567,'is_bot'=>false],'text'=>'/start '.$query['start']]];
if($link->claim($notificationUpdate,str_repeat('x',32))['claimed'])throw new RuntimeException('Wrong webhook secret accepted');
$claimed=$link->claim($notificationUpdate,$config['telegramWebhookSecret']);
if(!$claimed['claimed'])throw new RuntimeException('Notification claim failed');
$confirmation=['attemptId'=>$issuedLink['attemptId'],'code'=>$claimed['code']];
if($link->confirm($confirmation,array_replace($context,['sessionBinding'=>str_repeat('0',64),'confirmed'=>true]))['linked'])throw new RuntimeException('Wrong session linked');
if(!$link->confirm($confirmation,$context+['confirmed'=>true])['linked']||!$link->linked($subject))throw new RuntimeException('Notification confirmation failed');
if($link->confirm($confirmation,$context+['confirmed'=>true])['linked'])throw new RuntimeException('Notification replay accepted');
$archive=\MyVocalDiary\PersonalExport::build($pdo,$config,$subject);
if($archive['schemaVersion']!==2||count($archive['telegramBindings'])!==1||$archive['telegramBindings'][0]['chatId']!=='1234567')throw new RuntimeException('Telegram export mismatch');
$otherArchive=\MyVocalDiary\PersonalExport::build($pdo,$config,$registered['subjectId']);
if($otherArchive['telegramBindings']!==[])throw new RuntimeException('Cross-account Telegram export');

if($link->unlink($context+['confirmed'=>false]))throw new RuntimeException('Unconfirmed unlink accepted');
if(!$link->unlink($context+['confirmed'=>true])||$link->linked($subject))throw new RuntimeException('Notification unlink failed');
echo "Telegram notification binding lifecycle passed\n";

 // Reuse the retained attempt after unlink only after the issuance cooldown.
$q=$pdo->prepare('UPDATE shared_telegram_attempts SET issued_at=issued_at-61,expires_at=expires_at-61,window_started_at=window_started_at-61 WHERE application_id=? AND subject_id=?');
$q->execute(['myvocaldiary',$subject]);
$again=$link->begin($context);
if(!$again['issued'])throw new RuntimeException('Relink unavailable');
parse_str(parse_url($again['url'],PHP_URL_QUERY),$query);
$notificationUpdate['message']['text']='/start '.$query['start'];
$claimed=$link->claim($notificationUpdate,$config['telegramWebhookSecret']);
if(!$claimed['claimed']||!$link->confirm(['attemptId'=>$again['attemptId'],'code'=>$claimed['code']],$context+['confirmed'=>true])['linked'])throw new RuntimeException('Relink failed');
$scope=['applicationId'=>'myvocaldiary','subjectId'=>$subject,'requestId'=>bin2hex(random_bytes(32))];
if($lifecycle->freeze($scope)===null||$link->linked($subject))throw new RuntimeException('Frozen recipient available');
if(!$worker->run($subject,$scope['requestId']))throw new RuntimeException('Linked account erasure failed');
foreach(['shared_telegram_attempts','shared_telegram_bindings'] as $table){
    $q=$pdo->prepare("SELECT COUNT(*) FROM $table WHERE application_id=? AND subject_id=?");
    $q->execute(['myvocaldiary',$subject]);
    if((int)$q->fetchColumn()!==0)throw new RuntimeException('Residual Telegram binding');
}
echo "Telegram recipient freeze and erasure passed\n";

