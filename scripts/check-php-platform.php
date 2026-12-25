<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
$pdo=\MyVocalDiary\Database::connect([
    'dsn'=>getenv('TEST_MYSQL_DSN'),'user'=>getenv('TEST_MYSQL_USER'),'password'=>getenv('TEST_MYSQL_PASSWORD')
]);
if($pdo->query('SELECT DATABASE()')->fetchColumn()!=='myvocaldiary_test')throw new RuntimeException('Expected isolated test database');
$root=__DIR__.'/../vendor/nikitiniu5-21/shared-platform/database/mysql/';
foreach(['001_sessions.sql','002_accounts_profiles.sql','007_request_security.sql','018_contact_lookup_staging.sql','019_contact_lookup_active.sql','020_contact_lookup_consolidation.sql','021_contact_lookup_repeat.sql','034_registration_claims.sql','035_registration_onboarding_sessions.sql','036_consent.sql'] as $file){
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
$documents=['terms'=>['version'=>'test-v1','digest'=>hash('sha256','synthetic terms')],
    'personal_data_consent'=>['version'=>'test-v1','digest'=>hash('sha256','synthetic consent')]];
$choices=['terms'=>['accepted'=>true,'version'=>'test-v1'],'personal_data_consent'=>['accepted'=>true,'version'=>'test-v1']];
if(\MyVocalDiary\RegistrationConsent::validate($choices,$documents)!==$documents)throw new RuntimeException('Consent mismatch');
foreach([[],array_replace($choices,['terms'=>['accepted'=>false,'version'=>'test-v1']]),array_replace($choices,['terms'=>['accepted'=>true,'version'=>'old']])] as $invalid){
    try{\MyVocalDiary\RegistrationConsent::validate($invalid,$documents);throw new RuntimeException('Invalid consent accepted');}
    catch(\InvalidArgumentException $expected){}
}
echo "Product legal consent validation passed\n";

$registry=new \SharedPlatform\Consent\DocumentRegistry($pdo,'myvocaldiary');
foreach($documents as $type=>$doc)$registry->publish($type,$doc['version'],$doc['digest'],true);
$product=new \MyVocalDiary\RegistrationService($service,$documents);
$input=['displayName'=>'Synthetic teacher','password'=>'test-passphrase','passwordRepeat'=>'test-passphrase','role'=>'teacher','consents'=>$choices];
$registered=$product->begin($input,'synthetic-source');
if(!$registered['created'])throw new RuntimeException('Product registration failed');
$check=$pdo->prepare('SELECT requested_role FROM mvd_registration_profiles WHERE application_id=? AND subject_id=?');
$check->execute(['myvocaldiary',$registered['subjectId']]);
if($check->fetchColumn()!=='teacher')throw new RuntimeException('Role mismatch');
$check=$pdo->prepare('SELECT document_type,document_version,document_digest FROM mvd_registration_consents WHERE application_id=? AND subject_id=?');
$check->execute(['myvocaldiary',$registered['subjectId']]);
$rows=$check->fetchAll(PDO::FETCH_ASSOC);
if(count($rows)!==2)throw new RuntimeException('Missing consent records');
foreach($rows as $row){
    $doc=$documents[$row['document_type']];
    if($row['document_version']!==$doc['version']||$row['document_digest']!==$doc['digest'])throw new RuntimeException('Stored consent mismatch');
}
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
