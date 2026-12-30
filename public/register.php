<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
function respond(int $status,array $body):never{
    http_response_code($status);echo json_encode($body,JSON_THROW_ON_ERROR);exit;
}
function setResumeCookie(string $credential,int $ttl):void{
    if(!preg_match('/\Ar1_[a-f0-9]{64}\z/D',$credential)||$ttl<60||$ttl>604800)throw new RuntimeException('Invalid continuation credential');
    setcookie('__Host-mvd-resume',$credential,['expires'=>time()+$ttl,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
}
function clearResumeCookie():void{
    setcookie('__Host-mvd-resume','',['expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
}
$stage='initialization';
try{
    $path=getenv('MVD_PRIVATE_CONFIG');
    if(!$path||!is_file($path)||empty($_SERVER['HTTPS'])||$_SERVER['HTTPS']==='off')
        respond(503,['error'=>'registration_unavailable']);
    $config=require $path;
    if(($config['registrationEnabled']??false)!==true||($config['legalDocumentsPublished']??false)!==true)respond(503,['error'=>'registration_unavailable']);
    require __DIR__.'/../vendor/autoload.php';
    ini_set('session.use_strict_mode','1');
    ini_set('session.use_only_cookies','1');
    session_name('__Host-mvd');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
    if(!session_start())throw new RuntimeException('Session unavailable');
    $pdo=\MyVocalDiary\Database::connect($config['database']);
    $sessions=new \MyVocalDiary\AccountSession($pdo,$config['applicationId']);
    $scope=$sessions->scope($_SESSION);
    if($scope==='guest'&&(isset($_SESSION['authToken'])||isset($_SESSION['onboardingToken']))){
        if(!session_regenerate_id(true))throw new RuntimeException('Session rotation failed');
        $_SESSION=['csrf'=>bin2hex(random_bytes(32))];
    }
    if(($_SERVER['REQUEST_METHOD']??'')==='GET'){
        $_SESSION['csrf']??=bin2hex(random_bytes(32));
        $versions=[];
        foreach((new \SharedPlatform\Consent\DocumentRegistry($pdo,$config['applicationId']))->current() as $doc){
            if((int)$doc['required_for_registration']===1||in_array($doc['document_type'],['privacy','cookies'],true)){
                (new \MyVocalDiary\LegalDocumentStore($config['legalDocumentDirectory']))->read($doc['document_type'],$doc['document_version'],$doc['document_digest']);
                $versions[$doc['document_type']]=$doc['document_version'];
            }
        }
        foreach(['terms','personal_data_consent','privacy','cookies'] as $type)if(!isset($versions[$type]))respond(503,['error'=>'registration_unavailable']);
        $resumeCookie=$_COOKIE['__Host-mvd-resume']??'';
        $resumeAvailable=$scope==='guest'&&is_string($resumeCookie)&&preg_match('/\Ar1_[a-f0-9]{64}\z/D',$resumeCookie)===1;
        respond(200,['csrf'=>$_SESSION['csrf'],'documentVersions'=>$versions,'scope'=>$scope,'resumeAvailable'=>$resumeAvailable,'accountDeletionRequestsEnabled'=>($config['accountDeletionRequestsEnabled']??false)===true,'emailDeliveryEnabled'=>($config['emailDeliveryEnabled']??false)===true,'emailLinkEnabled'=>($config['emailLinkEnabled']??false)===true,'telegramEnabled'=>($config['telegramEnabled']??false)===true]);
    }
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){
        header('Allow: GET, POST');respond(405,['error'=>'method_not_allowed']);
    }
    $stage='request';
    $request=\MyVocalDiary\RegistrationRequest::parse($_SERVER,file_get_contents('php://input',false,null,0,16385),$config['origin'],$_SESSION['csrf']??'');
    $input=$request['input'];
    $action=$input['action']??'register';
    $stage='action';
    if(in_array($action,['booking_slots','booking_request','booking_decide'],true)){
        $subject=$sessions->subject($_SESSION);
        if($scope!=='authenticated'||$subject===null)respond(401,['error'=>'session_required']);
        $app=$config['applicationId'];
        try{
            if($action==='booking_decide'){
                if(!(new \MyVocalDiary\TeacherStudents($pdo,$app,$subject))->isTeacher())respond(403,['error'=>'teacher_required']);
                if(!is_bool($input['accept']??null))respond(400,['error'=>'invalid_lesson']);
                (new \MyVocalDiary\TeacherCalendar($pdo,$app,$subject))->decideRequest($input['id']??null,$input['accept']);
                respond(200,['ok'=>true]);
            }
            $card=$input['studentId']??null;
            if(!is_string($card)||!preg_match('/\A[a-f0-9]{32}\z/D',$card))respond(400,['error'=>'invalid_student_data']);
            $q=$pdo->prepare('SELECT teacher_subject_id FROM mvd_teacher_students WHERE application_id=? AND student_id=? AND linked_subject_id=? AND active=1');
            $q->execute([$app,$card,$subject]);$teachers=$q->fetchAll(\PDO::FETCH_COLUMN);
            if(count($teachers)!==1)respond(404,['error'=>'student_not_found']);
            $calendar=new \MyVocalDiary\TeacherCalendar($pdo,$app,$teachers[0]);
            if($action==='booking_slots')respond(200,['slots'=>$calendar->availableSlots($input['from']??null)]);
            $id=$calendar->requestSlot($subject,$card,$input['date']??null,$input['time']??null,$input['duration']??null);
            respond(201,['id'=>$id]);
        }catch(InvalidArgumentException){respond(400,['error'=>'invalid_lesson']);}
        catch(DomainException $e){
            if(in_array($e->getMessage(),['slot_unavailable','lesson_overlap'],true))respond(409,['error'=>$e->getMessage()]);
            if(in_array($e->getMessage(),['student_not_found','lesson_not_found'],true))respond(404,['error'=>$e->getMessage()]);
            if($e->getMessage()==='teacher_required')respond(403,['error'=>'teacher_required']);
            throw $e;
        }
    }
    if(in_array($action,['calendar_list','calendar_create','calendar_move','calendar_cancel','calendar_week_get','calendar_week_save','calendar_exceptions_get','calendar_exceptions_save'],true)){
        $subject=$sessions->subject($_SESSION);
        if($scope!=='authenticated'||$subject===null)respond(401,['error'=>'session_required']);
        if(!(new \MyVocalDiary\TeacherStudents($pdo,$config['applicationId'],$subject))->isTeacher())respond(403,['error'=>'teacher_required']);
        $calendar=new \MyVocalDiary\TeacherCalendar($pdo,$config['applicationId'],$subject);
        try{
            if($action==='calendar_exceptions_get')respond(200,['exceptions'=>$calendar->exceptions()]);
            if($action==='calendar_exceptions_save')respond(200,['exceptions'=>$calendar->saveExceptions($input['exceptions']??null)]);
            if($action==='calendar_week_get')respond(200,['week'=>$calendar->typicalWeek()]);
            if($action==='calendar_week_save')respond(200,['week'=>$calendar->saveTypicalWeek($input['week']??null)]);
            if($action==='calendar_list')respond(200,$calendar->list($input['from']??null));
            if($action==='calendar_move'){
                $calendar->move($input['id']??null,$input['date']??null,$input['time']??null,$input['duration']??null);
                respond(200,['ok'=>true]);
            }
            if($action==='calendar_cancel'){
                if(($input['confirmed']??null)!==true)respond(400,['error'=>'confirmation_required']);
                $calendar->cancel($input['id']??null);respond(200,['ok'=>true]);
            }
            $id=$calendar->create($input['studentId']??null,$input['date']??null,$input['time']??null,$input['duration']??null);
            respond(201,['id'=>$id]);
        }catch(InvalidArgumentException){respond(400,['error'=>'invalid_lesson']);}
        catch(DomainException $e){
            if(in_array($e->getMessage(),['lesson_overlap','lesson_not_scheduled'],true))respond(409,['error'=>$e->getMessage()]);
            if($e->getMessage()==='lesson_not_found')respond(404,['error'=>'lesson_not_found']);
            if($e->getMessage()==='student_not_found')respond(404,['error'=>'student_not_found']);
            if($e->getMessage()==='teacher_required')respond(403,['error'=>'teacher_required']);
            throw $e;
        }
    }
    if(in_array($action,['issue_profile_contact','confirm_profile_contact'],true)){
        $subject=$sessions->subject($_SESSION);
        if($scope!=='authenticated'||$subject===null)respond(401,['error'=>'session_required']);
        $role=$pdo->prepare('SELECT requested_role FROM mvd_registration_profiles WHERE application_id=? AND subject_id=?');
        $role->execute([$config['applicationId'],$subject]);
        if($role->fetchColumn()!=='student')respond(403,['error'=>'student_required']);
        $channel=$input['channel']??null;
        if(!in_array($channel,['email','phone'],true))respond(400,['error'=>'invalid_contact']);
        if(($channel==='email'&&($config['emailLinkEnabled']??false)!==true)||
           ($channel==='phone'&&($config['telegramEnabled']??false)!==true))respond(503,['error'=>'delivery_unavailable']);
        $binding=hash('sha256',$_SESSION['authToken']);
        $verification=\MyVocalDiary\ProfileContactVerification::fromConfig($pdo,$config,$channel);
        try{
            if($action==='issue_profile_contact'){
                $login=\MyVocalDiary\RegistrationBootstrap::login($config)->login($input,$request['source']);
                if(!($login['authenticated']??false)){
                    if(($login['onboarding']??false)&&is_string($login['token']??null))
                        (new \SharedPlatform\Auth\PdoOnboardingSessionStore($pdo))->revoke($config['applicationId'],$login['token']);
                    respond(401,['error'=>'invalid_credentials']);
                }
                $temporary=['authToken'=>$login['token']];
                try{$verifiedSubject=$sessions->subject($temporary);}
                finally{$sessions->revoke($temporary);}
                if($verifiedSubject!==$subject)respond(401,['error'=>'invalid_credentials']);
                $newContact=$input['newContact']??null;
                if($newContact!==null&&(!is_string($newContact)||strlen($newContact)>254))respond(400,['error'=>'invalid_contact']);
                respond(200,$verification->issue($_SESSION,$subject,$binding,$channel,$request['source'],$newContact));
            }
            $proof=$input['proof']??'';
            if(!is_string($proof)||strlen($proof)>64)respond(400,['error'=>'invalid_confirmation']);
            if(!$verification->finish($_SESSION,$subject,$binding,$channel,$proof,$request['source']))respond(400,['error'=>'contact_not_confirmed']);
            respond(200,['verified'=>true]);
        }catch(InvalidArgumentException){respond(400,['error'=>'invalid_contact']);}
        catch(DomainException $e){
            $code=$e->getMessage();
            if($code==='contact_rate_limited')respond(429,['error'=>$code]);
            if($code==='delivery_unavailable')respond(503,['error'=>$code]);
            if($code==='contact_unavailable')respond(409,['error'=>$code]);
            throw $e;
        }
    }
    if(in_array($action,['student_lessons','student_profile_contacts'],true)){
        $subject=$sessions->subject($_SESSION);
        if($scope!=='authenticated'||$subject===null)respond(401,['error'=>'session_required']);
        $role=$pdo->prepare('SELECT requested_role FROM mvd_registration_profiles WHERE application_id=? AND subject_id=?');
        $role->execute([$config['applicationId'],$subject]);
        if($role->fetchColumn()!=='student')respond(403,['error'=>'student_required']);
        if($action==='student_lessons'){
            try{respond(200,(new \MyVocalDiary\StudentConnections($pdo,$config['applicationId'],$subject))->lessons($input['from']??null));}
            catch(InvalidArgumentException){respond(400,['error'=>'invalid_student_data']);}
        }
        $auth=\MyVocalDiary\PersonalExport::auth($pdo,$config,$subject);
        $contacts=[];
        foreach($auth['contacts'] as $c){
            if(in_array($c['channel'],['email','phone'],true))$contacts[]=[
                'channel'=>$c['channel'],'value'=>$c['value'],'verified'=>$c['verifiedAt']!==null&&(int)$c['verifiedAt']>0,'primary'=>(bool)$c['isPrimary']];
        }
        respond(200,['contacts'=>$contacts]);
    }
    if(in_array($action,['students_list','students_create','students_update','students_disable','students_restore','students_invite','students_invite_id','students_revoke_invite','student_connections','student_invite_preview','student_invite_accept'],true)){
        $subject=$sessions->subject($_SESSION);
        if($scope!=='authenticated'||$subject===null)respond(401,['error'=>'session_required']);
        $students=new \MyVocalDiary\TeacherStudents($pdo,$config['applicationId'],$subject,$config['contactEncryptionKey']??null);
        $connections=new \MyVocalDiary\StudentConnections($pdo,$config['applicationId'],$subject);
        try{
            if($action==='student_connections')respond(200,$connections->connections());
            if($action==='student_invite_preview')respond(200,['invitation'=>$connections->preview($input['code']??null)]);
            if($action==='student_invite_accept'){
                if(($input['confirmed']??null)!==true)respond(400,['error'=>'confirmation_required']);
                $connections->accept($input['code']??null,$input['id']??null);
                respond(200,$connections->connections());
            }
            if(!$students->isTeacher())respond(403,['error'=>'teacher_required']);
            $extra=[];
            if($action==='students_create'){
                $students->create($input['firstName']??null,$input['lastName']??null);
            }elseif($action==='students_update'){
                if(!$students->update($input['id']??null,$input['firstName']??null,$input['lastName']??null,$input['phone']??'',$input['email']??'',$input['note']??''))respond(404,['error'=>'student_not_found']);
            }elseif($action==='students_invite'||$action==='students_invite_id'){
                if($action==='students_invite_id'&&!is_string($input['accountId']??null))respond(400,['error'=>'invalid_student_data']);
                $extra['invitation']=$connections->issue($input['id']??null,$action==='students_invite_id'?$input['accountId']:null);
            }elseif($action==='students_revoke_invite'){
                $connections->revoke($input['id']??null);
            }elseif($action!=='students_list'){
                if($action==='students_disable'&&($input['confirmed']??null)!==true)respond(400,['error'=>'confirmation_required']);
                if(!$students->setActive($input['id']??null,$action==='students_restore'))respond(404,['error'=>'student_not_found']);
            }
            respond(200,['students'=>$students->list()]+$extra);
        }catch(InvalidArgumentException){respond(400,['error'=>'invalid_student_data']);}
        catch(DomainException $e){
            if($e->getMessage()==='student_not_found')respond(404,['error'=>'student_not_found']);
            if(in_array($e->getMessage(),['invitation_unavailable','account_already_connected'],true))respond(409,['error'=>$e->getMessage()]);
            throw $e;
        }
    }
    if($action==='resume_registration'){
        if($scope!=='guest'||isset($_SESSION['authToken'])||isset($_SESSION['onboardingToken']))respond(409,['error'=>'session_exists']);
        $credential=$_COOKIE['__Host-mvd-resume']??'';
        $password=$input['password']??null;
        if(!is_string($credential)||!is_string($password))respond(401,['error'=>'invalid_credentials']);
        $continued=\MyVocalDiary\RegistrationBootstrap::resume($config)->resume($request['source'],$credential,$password);
        if(!($continued['onboarding']??false))respond(401,['error'=>'invalid_credentials']);
        if(!session_regenerate_id(true))throw new RuntimeException('Session rotation failed');
        $_SESSION=['onboardingToken'=>$continued['token'],'csrf'=>bin2hex(random_bytes(32))];
        setResumeCookie($continued['resumeCredential'],$continued['resumeTtlSeconds']);
        respond(200,['resumed'=>true,'scope'=>'onboarding']);
    }
    if($action==='notification_link_status'){
        $subject=$sessions->subject($_SESSION);
        if($scope!=='authenticated'||$subject===null)respond(401,['error'=>'session_required']);
        respond(200,['linked'=>\MyVocalDiary\TelegramNotificationLink::fromConfig($config)->linked($subject)]);
    }
    if(in_array($action,['begin_notification_link','confirm_notification_link','unlink_notification'],true)){
        $subject=$sessions->subject($_SESSION);
        if($scope!=='authenticated'||$subject===null)respond(401,['error'=>'session_required']);
        // Reauthenticate using the existing rate-limited contact/password service.
        $login=\MyVocalDiary\RegistrationBootstrap::login($config)->login($input,$request['source']);
        if(!($login['authenticated']??false))respond(401,['error'=>'invalid_credentials']);
        $temporary=['authToken'=>$login['token']];
        try{$verifiedSubject=$sessions->subject($temporary);}
        finally{$sessions->revoke($temporary);}
        if($verifiedSubject!==$subject)respond(401,['error'=>'invalid_credentials']);
        if($action==='begin_notification_link'&&($config['telegramEnabled']??false)!==true)respond(503,['error'=>'delivery_unavailable']);
        $context=['subjectId'=>$subject,'sessionVerified'=>true,'reauthenticated'=>true,'sessionBinding'=>hash('sha256',$_SESSION['authToken'])];
        $link=\MyVocalDiary\TelegramNotificationLink::fromConfig($config);
        if($action==='unlink_notification'){
            if(($input['confirmed']??null)!==true)respond(400,['error'=>'confirmation_required']);
            $link->unlink($context+['confirmed'=>true]);
            unset($_SESSION['notificationAttempt']);
            respond(200,['linked'=>$link->linked($subject)]);
        }
        if($action==='begin_notification_link'){
            $result=$link->begin($context);
            if(!($result['issued']??false))respond(429,['error'=>'link_unavailable']);
            $_SESSION['notificationAttempt']=$result['attemptId'];
            respond(200,['issued'=>true,'url'=>$result['url'],'expiresAt'=>$result['expiresAt']]);
        }
        $attempt=$_SESSION['notificationAttempt']??null;
        if(!is_string($attempt)||($input['confirmed']??null)!==true)respond(400,['error'=>'confirmation_required']);
        $result=$link->confirm(['attemptId'=>$attempt,'code'=>$input['code']??null],$context+['confirmed'=>true]);
        if(!($result['linked']??false))respond(400,['error'=>'invalid_confirmation']);
        unset($_SESSION['notificationAttempt']);
        respond(200,['linked'=>true]);
    }
    if($action==='request_account_deletion'){
        $subject=$sessions->subject($_SESSION);
        if($subject===null)respond(401,['error'=>'session_required']);
        if(($input['confirmed']??null)!==true)respond(400,['error'=>'confirmation_required']);
        if(($config['accountDeletionRequestsEnabled']??false)!==true)respond(503,['error'=>'deletion_unavailable']);
        $store=new \SharedPlatform\Auth\PdoAccountLifecycleStore($pdo);
        $deletion=$store->freeze(['applicationId'=>$config['applicationId'],'subjectId'=>$subject,'requestId'=>bin2hex(random_bytes(32))]);
        if($deletion===null)respond(404,['error'=>'account_unavailable']);
        $_SESSION=[];
        if(!session_destroy())throw new RuntimeException('Session destruction failed');
        setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
        clearResumeCookie();
        respond(200,['requested'=>true,'requestId'=>$deletion['requestId'],'scope'=>'guest']);
    }
    if($action==='export_personal_data'){
        $subject=$sessions->subject($_SESSION);
        if($subject===null||$scope!=='authenticated')respond(401,['error'=>'session_required']);
        respond(200,\MyVocalDiary\PersonalExport::build($pdo,$config,$subject));
    }
    if($action==='consent_history'){
        $subject=$sessions->subject($_SESSION);
        if($subject===null)respond(401,['error'=>'session_required']);
        $after=$input['after']??0;
        if(!is_int($after)||$after<0)respond(400,['error'=>'invalid_cursor']);
        $history=new \SharedPlatform\Consent\ConsentLifecycle($pdo,$config['applicationId']);
        respond(200,['events'=>$history->exportPage($subject,$after,100)]);
    }
    if($action==='get_profile'||$action==='update_profile'){
        $subject=$sessions->subject($_SESSION);
        if($subject===null)respond(401,['error'=>'session_required']);
        $names=new \SharedPlatform\Auth\DisplayNameService($pdo,$config['applicationId']);
        if($action==='update_profile'){
            if(!is_string($input['displayName']??null))respond(400,['error'=>'invalid_name']);
            if(!$names->update($subject,$input['displayName']))respond(403,['error'=>'profile_unavailable']);
        }
        $profile=$names->get($subject);
        $role=$pdo->prepare('SELECT requested_role FROM mvd_registration_profiles WHERE application_id=? AND subject_id=?');
        $role->execute([$config['applicationId'],$subject]);
        $value=$role->fetchColumn();
        if($profile===null||$value===false)respond(404,['error'=>'profile_unavailable']);
        respond(200,['profile'=>$profile+['role'=>$value]]);
    }
    if($action==='logout'){
        if($scope==='onboarding'&&is_string($_SESSION['onboardingToken']??null)){
            $onboardingStore=new \SharedPlatform\Auth\PdoOnboardingSessionStore($pdo);
            if(method_exists($onboardingStore,'revokeAll')){
                if(!$onboardingStore->revokeAll($config['applicationId'],$_SESSION['onboardingToken']))respond(401,['error'=>'session_unavailable']);
            }else{
                $onboardingStore->revoke($config['applicationId'],$_SESSION['onboardingToken']);
            }
        }
        $sessions->revoke($_SESSION);
        $_SESSION=[];
        if(!session_destroy())throw new RuntimeException('Session destruction failed');
        setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
        clearResumeCookie();
        respond(200,['scope'=>'guest']);
    }
    if($action==='issue_telegram_recovery'||$action==='confirm_telegram_recovery'){
        if($scope!=='guest')respond(409,['error'=>'session_exists']);
        if($action==='issue_telegram_recovery'&&($config['telegramEnabled']??false)!==true)respond(503,['error'=>'delivery_unavailable']);
        $recovery=\MyVocalDiary\RegistrationBootstrap::telegramRecovery($config);
        if($action==='issue_telegram_recovery'){
            $phone=$input['phone']??null;
            if(!is_string($phone)||!preg_match('/\A\+[1-9][0-9]{6,14}\z/D',$phone))respond(400,['error'=>'invalid_contact']);
            $binding=bin2hex(random_bytes(32));
            $issued=$recovery->issue($binding,$phone,$request['source']);
            if($issued===null)respond(429,['error'=>'recovery_unavailable']);
            $_SESSION['telegramRecovery']=['binding'=>$binding,'challenge'=>$issued['challenge'],'phone'=>$phone];
            respond(200,['issued'=>true,'url'=>$issued['url'],'ttlSeconds'=>$issued['ttlSeconds']]);
        }
        $claim=$_SESSION['telegramRecovery']??null;
        if(!is_array($claim))respond(400,['error'=>'invalid_confirmation']);
        $reset=$recovery->finish($claim['binding'],$claim['challenge'],$claim['phone'],$request['source']);
        if($reset===null)respond(400,['error'=>'contact_not_confirmed']);
        unset($_SESSION['telegramRecovery']);
        respond(200,['token'=>$reset['token'],'expiresAt'=>$reset['expiresAt']]);
    }
    if($action==='request_recovery'||$action==='reset_password'){
        if($scope!=='guest')respond(409,['error'=>'session_exists']);
        if($action==='request_recovery'&&($config['emailDeliveryEnabled']??false)!==true)respond(503,['error'=>'delivery_unavailable']);
        $recovery=\MyVocalDiary\RegistrationBootstrap::recovery($config);
        if($action==='request_recovery'){
            if(!is_string($input['contact']??null)||!filter_var(trim($input['contact']),FILTER_VALIDATE_EMAIL))respond(400,['error'=>'invalid_contact']);
            $recovery->request($input,$request['source']);
            respond(200,['requested'=>true]);
        }
        $reset=$recovery->redeem($input,$request['source']);
        if(!$reset['reset'])respond(400,['error'=>'invalid_or_expired_reset']);
        if(!session_regenerate_id(true))throw new RuntimeException('Session rotation failed');
        $_SESSION=['csrf'=>bin2hex(random_bytes(32))];
        respond(200,['reset'=>true]);
    }
    if($action==='login'){
        if(isset($_SESSION['onboardingToken'])||isset($_SESSION['authToken']))respond(409,['error'=>'session_exists']);
        $login=\MyVocalDiary\RegistrationBootstrap::login($config)->login($input,$request['source']);
        if($login['authenticated']??false){
            if(!session_regenerate_id(true))throw new RuntimeException('Session rotation failed');
            $_SESSION=['authToken'=>$login['token'],'csrf'=>bin2hex(random_bytes(32))];
            clearResumeCookie();
            respond(200,['authenticated'=>true,'scope'=>'authenticated']);
        }
        if($login['onboarding']??false){
            if(!session_regenerate_id(true))throw new RuntimeException('Session rotation failed');
            $_SESSION=['onboardingToken'=>$login['token'],'csrf'=>bin2hex(random_bytes(32))];
            clearResumeCookie();
            respond(200,['authenticated'=>false,'onboarding'=>true,'scope'=>'onboarding']);
        }
        respond(401,['error'=>'invalid_credentials']);
    }
    if($action==='issue_telegram'||$action==='confirm_telegram'){
        $token=$_SESSION['onboardingToken']??null;
        if($scope!=='onboarding'||!is_string($token))respond(401,['error'=>'onboarding_required']);
        if($action==='issue_telegram'&&($config['telegramEnabled']??false)!==true)respond(503,['error'=>'delivery_unavailable']);
        $telegram=\MyVocalDiary\RegistrationBootstrap::telegram($config);
        if($action==='issue_telegram'){
            $phone=$input['phone']??null;
            if(!is_string($phone)||!preg_match('/\A\+[1-9][0-9]{6,14}\z/D',$phone))respond(400,['error'=>'invalid_contact']);
            $issued=$telegram->issue($token,$phone,$request['source']);
            if($issued===null)respond(429,['error'=>'contact_not_confirmed']);
            $_SESSION['telegramClaim']=['challenge'=>$issued['challenge'],'phone'=>$phone];
            respond(200,['issued'=>true,'url'=>$issued['url'],'ttlSeconds'=>$issued['ttlSeconds']]);
        }
        $claim=$_SESSION['telegramClaim']??null;
        if(!is_array($claim))respond(400,['error'=>'invalid_confirmation']);
        $verified=$telegram->finish($token,$claim['challenge'],$claim['phone'],$request['source']);
        if(!$verified['activated'])respond(400,['error'=>'contact_not_confirmed']);
        if(!session_regenerate_id(true))throw new RuntimeException('Session rotation failed');
        $_SESSION=['authToken'=>$verified['token'],'csrf'=>bin2hex(random_bytes(32))];
        clearResumeCookie();
        respond(200,['activated'=>true,'scope'=>'authenticated']);
    }
    if($action==='issue_email_link'||$action==='confirm_email_link'){
        $token=$_SESSION['onboardingToken']??null;
        if($scope!=='onboarding'||!is_string($token))respond(401,['error'=>'onboarding_required']);
        if(($config['emailLinkEnabled']??false)!==true)respond(503,['error'=>'delivery_unavailable']);
        $contacts=\MyVocalDiary\RegistrationBootstrap::contacts($config,true);
        if($action==='issue_email_link'){
            if(!is_string($input['contact']??null))respond(400,['error'=>'invalid_contact']);
            $claim=$contacts->issueEmailLink($token,$input['contact'],$request['source']);
            if(!$claim['issued'])respond(429,['error'=>'email_link_unavailable']);
            respond(200,['issued'=>true,'ttlSeconds'=>$claim['ttlSeconds']]);
        }
        foreach(['claimId','credential','proof'] as $field)
            if(!is_string($input[$field]??null))respond(400,['error'=>'invalid_confirmation']);
        $verified=$contacts->confirmEmailLink($token,$input['claimId'],$input['credential'],$input['proof'],$request['source']);
        if(!$verified['activated'])respond(400,['error'=>'contact_not_confirmed']);
        if(!session_regenerate_id(true))throw new RuntimeException('Session rotation failed');
        $_SESSION=['authToken'=>$verified['token'],'csrf'=>bin2hex(random_bytes(32))];
        clearResumeCookie();
        respond(200,['activated'=>true,'scope'=>'authenticated']);
    }
    if($action==='issue_contact'||$action==='confirm_contact'){
        $token=$_SESSION['onboardingToken']??null;
        if(!is_string($token))respond(401,['error'=>'onboarding_required']);
        if($action==='issue_contact'&&($config['emailDeliveryEnabled']??false)!==true)respond(503,['error'=>'delivery_unavailable']);
        $contacts=\MyVocalDiary\RegistrationBootstrap::contacts($config);
        if($action==='issue_contact'){
            if(!is_string($input['contact']??null)||!filter_var(trim($input['contact']),FILTER_VALIDATE_EMAIL))respond(400,['error'=>'invalid_contact']);
            $claim=$contacts->issue($token,$input['contact'],$request['source']);
            if(!$claim['issued'])respond(400,['error'=>'contact_not_confirmed']);
            $_SESSION['contactClaim']=['id'=>$claim['claimId'],'credential'=>$claim['credential']];
            respond(200,['issued'=>true,'ttlSeconds'=>$claim['ttlSeconds']]);
        }
        $claim=$_SESSION['contactClaim']??null;
        if(!is_array($claim)||!is_string($input['code']??null))respond(400,['error'=>'invalid_confirmation']);
        $verified=$contacts->confirm($token,$claim['id'],$claim['credential'],$input['code'],$request['source']);
        if(!$verified['activated'])respond(400,['error'=>'contact_not_confirmed']);
        if(!session_regenerate_id(true))throw new RuntimeException('Session rotation failed');
        $_SESSION=['authToken'=>$verified['token'],'csrf'=>bin2hex(random_bytes(32))];
        clearResumeCookie();
        respond(200,['activated'=>true,'scope'=>'authenticated']);
    }
    if($action!=='register')respond(400,['error'=>'invalid_action']);
    if(isset($_SESSION['onboardingToken'])||isset($_SESSION['authToken']))respond(409,['error'=>'session_exists']);
    $published=[];
    foreach((new \SharedPlatform\Consent\DocumentRegistry($pdo,$config['applicationId']))->current() as $doc){
        if((int)$doc['required_for_registration']===1||in_array($doc['document_type'],['privacy','cookies'],true)){
            (new \MyVocalDiary\LegalDocumentStore($config['legalDocumentDirectory']))->read($doc['document_type'],$doc['document_version'],$doc['document_digest']);
            $published[$doc['document_type']]=true;
        }
    }
    foreach(['terms','personal_data_consent','privacy','cookies'] as $type)
        if(!isset($published[$type]))respond(503,['error'=>'registration_unavailable']);
    $stage='registration';
    $result=\MyVocalDiary\RegistrationBootstrap::service($config)->begin($request['input'],$request['source']);
    if(!$result['created'])respond(429,['error'=>'registration_not_completed']);
    $stage='post_registration';
    if(!session_regenerate_id(true))throw new RuntimeException('Session rotation failed');
    $_SESSION=['onboardingToken'=>$result['token'],'csrf'=>bin2hex(random_bytes(32))];
    if(isset($result['resumeCredential'],$result['resumeTtlSeconds']))setResumeCookie($result['resumeCredential'],$result['resumeTtlSeconds']);
    else clearResumeCookie();
    $emailLinkSent=null;
    if(($config['emailLinkEnabled']??false)===true&&str_contains($input['contact'],'@')){
        // Registration is already committed; SMTP failure must not undo the pending account.
        $emailLinkSent=false;
        try{
            $sent=\MyVocalDiary\RegistrationBootstrap::contacts($config,true)->issueEmailLink($result['token'],$input['contact'],$request['source']);
            $emailLinkSent=$sent['issued']===true;
        }catch(Throwable){error_log('MyVocalDiary registration email unavailable');}
    }
    respond(201,['created'=>true,'scope'=>'onboarding','emailLinkSent'=>$emailLinkSent]);
}catch(InvalidArgumentException|JsonException $e){
    // Only fixed codes leave this boundary. Never return/log exception text, input or credentials.
    $code='invalid_registration';
    if($stage==='request'){
        $code=match($e->getMessage()){
            'Invalid request token'=>'session_expired',
            'Invalid request origin or method','Invalid request body','Invalid source','Invalid registration payload'=>'invalid_request',
            default=>$e instanceof JsonException?'invalid_request':'invalid_registration',
        };
    }elseif($stage==='registration'){
        $code=match($e->getMessage()){
            'Invalid role'=>'invalid_role',
            'Invalid registration contact','Phone must use international format'=>'invalid_contact',
            'Passwords must match'=>'password_mismatch',
            'Invalid password'=>'invalid_password',
            'Display name required','Invalid display name'=>'invalid_name',
            'Invalid consents','Required consent missing'=>'consent_required',
            'Document version changed'=>'consent_version_changed',
            default=>'invalid_registration',
        };
    }
    error_log('MyVocalDiary request rejected stage='.$stage.' code='.$code);
    respond(400,['error'=>$code]);
}catch(Throwable $e){
    if($stage==='registration'&&$e instanceof RuntimeException&&$e->getMessage()==='Pending contact already claimed'){
        // Neutral guidance; do not identify the account or its status.
        error_log('MyVocalDiary request rejected stage=registration code=registration_not_completed');
        respond(409,['error'=>'registration_not_completed']);
    }
    error_log('MyVocalDiary registration unavailable stage='.$stage.' class='.get_class($e));
    respond(503,['error'=>'registration_unavailable']);
}

