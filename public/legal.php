<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header('Content-Type: text/plain; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
try{
    if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true)){
        header('Allow: GET, HEAD');http_response_code(405);exit;
    }
    $path=getenv('MVD_PRIVATE_CONFIG');
    if(!$path||!is_file($path)||empty($_SERVER['HTTPS'])||$_SERVER['HTTPS']==='off')throw new RuntimeException('Unavailable');
    $config=require $path;
    if(($config['legalDocumentsPublished']??false)!==true)throw new RuntimeException('Unavailable');
    require __DIR__.'/../vendor/autoload.php';
    \MyVocalDiary\RuntimeAdmission::withRuntime($config, static function() use ($config): void {
    $type=$_GET['type']??null;
    $version=$_GET['version']??null;
    if(!is_string($type)||!is_string($version)){http_response_code(400);exit;}
    $pdo=\MyVocalDiary\Database::connect($config['database']);
    $q=$pdo->prepare('SELECT document_digest FROM shared_consent_document_versions WHERE application_id=? AND document_type=? AND document_version=?');
    $q->execute([$config['applicationId'],$type,$version]);
    $digest=$q->fetchColumn();
    if(!is_string($digest)){http_response_code(404);exit;}
    $bytes=(new \MyVocalDiary\LegalDocumentStore($config['legalDocumentDirectory']))->read($type,$version,$digest);
    if($_SERVER['REQUEST_METHOD']==='GET')echo $bytes;
    });
}catch(Throwable $e){
    http_response_code(503);echo 'Документ временно недоступен.';
}
