<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
$method=$_SERVER['REQUEST_METHOD']??'GET';
if(!in_array($method,['GET','HEAD'],true)){
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}
$path=getenv('MVD_PRIVATE_CONFIG');
if(!$path||!is_file($path)||is_link($path)||empty($_SERVER['HTTPS'])||$_SERVER['HTTPS']==='off'){
    http_response_code(503);
    exit('Сервис временно недоступен.');
}
try{
    $config=require $path;
    $live=($config['registrationEnabled']??false)===true
        &&($config['liveRegistrationUi']??false)===true
        &&($config['legalDocumentsPublished']??false)===true;
    if(!$live)throw new RuntimeException('Registration gates are closed');
    $view=$_GET['view']??null;
    if(in_array($view,['students','calendar','student'],true)){
        require __DIR__.'/../vendor/autoload.php';
        ini_set('session.use_strict_mode','1');
        ini_set('session.use_only_cookies','1');
        session_name('__Host-mvd');
        session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
        if(!session_start())throw new RuntimeException('Session unavailable');
        $pdo=\MyVocalDiary\Database::connect($config['database']);
        $sessions=new \MyVocalDiary\AccountSession($pdo,$config['applicationId']);
        $subject=$sessions->subject($_SESSION);
        if($sessions->scope($_SESSION)!=='authenticated'||$subject===null){
            header('Location: ./',true,302);
            exit;
        }
        $role=$pdo->prepare('SELECT requested_role FROM mvd_registration_profiles WHERE application_id=? AND subject_id=?');
        $role->execute([$config['applicationId'],$subject]);
        if($view==='student'?$role->fetchColumn()!=='student':!(new \MyVocalDiary\TeacherStudents($pdo,$config['applicationId'],$subject))->isTeacher()){header('Location: ./',true,302);exit;}
        session_write_close();
        $html=file_get_contents(__DIR__.'/'.($view==='student'?'student.html':($view==='calendar'?'calendar.html':'students.html')));
        if(!is_string($html)||$html==='')throw new RuntimeException('Cabinet page unavailable');
        if($view==='student'){
            $script=file_get_contents(__DIR__.'/student-ui.js');
            if(!is_string($script)||$script==='')throw new RuntimeException('Student script unavailable');
            $html=str_replace('<script type="module" src="./student-ui.js"></script>','<script type="module">'.$script.'</script>',$html);
        }
        if($method==='GET')echo $html;
        exit;
    }
    $html=file_get_contents(__DIR__.'/registration.html');
    if(!is_string($html)||$html==='')throw new RuntimeException('Registration page unavailable');
    $html=str_replace('<html lang="ru">','<html lang="ru" data-live-registration="true">',$html);
    $html=str_replace('</body>','<script type="module" src="./registration-ui.js"></script></body>',$html);
    if($method==='GET')echo $html;
}catch(Throwable){
    http_response_code(503);
    echo 'Сервис временно недоступен.';
}

