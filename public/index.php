<?php
declare(strict_types=1);
// UI preview only; no account creation or credential processing.
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
$method=$_SERVER['REQUEST_METHOD']??'GET';
if(!in_array($method,['GET','HEAD'],true)){
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}
header('Content-Type: text/html; charset=UTF-8');
if($method==='GET'){
    $html=file_get_contents(__DIR__.'/../prototype/registration/index.html');
    $path=getenv('MVD_PRIVATE_CONFIG');
    $live=false;
    if($path&&is_file($path)&&!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'){
        try{
            $config=require $path;
            $live=($config['registrationEnabled']??false)===true
                &&($config['liveRegistrationUi']??false)===true
                &&($config['legalDocumentsPublished']??false)===true;
        }catch(Throwable){$live=false;}
    }
    if($live){
        $html=str_replace('<html lang="ru">','<html lang="ru" data-live-registration="true">',$html);
        $html=str_replace('</body>','<script type="module" src="./registration-ui.js"></script></body>',$html);
        $html=str_replace('Прототип интерфейса. Не вводите реальные персональные данные. Данные не отправляются и не сохраняются.','Регистрация в MyVocalDiary.',$html);
        $html=str_replace('<button class="secondary" data-view="profile">Посмотреть макет кабинета</button>','',$html);
    }
    echo $html;
}
