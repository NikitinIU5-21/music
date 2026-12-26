<?php
declare(strict_types=1);
require_once __DIR__.'/reg-public-entrypoints.php';

// Publication is bootstrap-only; caller holds both deployment locks.
function bootstrapPublicFiles(string $stage,string $target): array {
    $files=publicEntrypoints($target);
    foreach (['registration-client.js','registration-ui.js'] as $name) {
        $raw=file_get_contents($stage.'/public/'.$name);
        if ($raw===false || $raw==='') throw new RuntimeException('Missing public asset');
        $files[$name]=$raw;
    }
    return $files;
}
function bootstrapHttpCheck(string $stage,array $files): void {
    $base='https://myvocaldiary.ru/';
    $ctx=stream_context_create(['http'=>['timeout'=>15,'ignore_errors'=>true,'follow_location'=>0,'header'=>"Cache-Control: no-cache\r\n"],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
    $expected=file_get_contents($stage.'/prototype/registration/index.html');
    $checks=[''=>[200,$expected],'index.php'=>[200,$expected],
        'registration-client.js'=>[200,$files['registration-client.js']],
        'registration-ui.js'=>[200,$files['registration-ui.js']]];
    foreach ($checks as $path=>[$status,$body]) {
        $url=$base.$path.'?deploy_check='.bin2hex(random_bytes(8));
        $response=@file_get_contents($url,false,$ctx,0,2*1024*1024);
        if (!isset($http_response_header[0]) || !preg_match('~^HTTP/\\S+ '.(int)$status.'(?: |$)~',$http_response_header[0]) || $response===false || $response!==$body) {
            throw new RuntimeException('HTTPS check failed: '.$path);
        }
    }
    // register.php is stateful: CSRF is random and the response depends on
    // installed feature flags. Accept only the documented closed response
    // or a structurally valid guest bootstrap; never perform a registration.
    $url=$base.'register.php?deploy_check='.bin2hex(random_bytes(8));
    $response=@file_get_contents($url,false,$ctx,0,2*1024*1024);
    $statusLine=$http_response_header[0]??'';
    if ($response===false) throw new RuntimeException('HTTPS check failed: register.php');
    if (preg_match('~^HTTP/\\S+ 503(?: |$)~',$statusLine)) {
        if (json_decode($response,true)!==['error'=>'registration_unavailable']) throw new RuntimeException('HTTPS closed-state check failed: register.php');
    } elseif (preg_match('~^HTTP/\\S+ 200(?: |$)~',$statusLine)) {
        $payload=json_decode($response,true);
        if (!is_array($payload)
            || !is_string($payload['csrf']??null) || !preg_match('/^[a-f0-9]{64}$/D',$payload['csrf'])
            || ($payload['scope']??null)!=='guest'
            || !is_array($payload['documentVersions']??null)
            || !isset($payload['documentVersions']['terms'],$payload['documentVersions']['personal_data_consent'],$payload['documentVersions']['privacy'],$payload['documentVersions']['cookies'])
            || !is_bool($payload['resumeAvailable']??null)
            || !is_bool($payload['accountDeletionRequestsEnabled']??null)) {
            throw new RuntimeException('HTTPS guest-state check failed: register.php');
        }
    } else {
        throw new RuntimeException('HTTPS status check failed: register.php');
    }
}
function publishBootstrap(string $home,string $stage,string $target,string $backup,array $baseline): void {
    if ($home!=='/var/www/u3753675/data') throw new RuntimeException('Unexpected home');
    $public=$home.'/www/myvocaldiary.ru';
    $private=$home.'/myvocaldiary-private';
    if (realpath($public)!==$public || realpath($backup)!==$backup || !str_starts_with($backup,$private.'/backups/')) throw new RuntimeException('Unsafe publication root');
    $files=bootstrapPublicFiles($stage,$target);
    $expected=$baseline['public_files']['index.html']??'';
    $landing=$public.'/index.html';
    if (is_link($landing) || hash_file('sha256',$landing)!==$expected || hash_file('sha256',$backup.'/public/index.html')!==$expected) throw new RuntimeException('Landing changed');
    foreach ($files as $name=>$raw) {
        if (file_exists($public.'/'.$name) || is_link($public.'/'.$name)) throw new RuntimeException('Public destination occupied');
    }
    $temp=$backup.'/publication';
    if (!mkdir($temp,0700)) throw new RuntimeException('Cannot stage public files');
    foreach ($files as $name=>$raw) {
        $path=$temp.'/'.$name;
        if (file_put_contents($path,$raw,LOCK_EX)!==strlen($raw) || !chmod($path,0644)) throw new RuntimeException('Cannot prepare public file');
    }
    $created=[];
    $moved=false;
    $marker=$private.'/installed-release.json';
    if (file_exists($marker) || is_link($marker)) throw new RuntimeException('Installed marker exists');
    try {
        foreach ($files as $name=>$raw) {
            // Hard-link creation fails rather than overwriting an unexpected destination.
            if (!link($temp.'/'.$name,$public.'/'.$name)) throw new RuntimeException('Cannot publish file');
            $created[]=$name;
        }
        if (hash_file('sha256',$landing)!==$expected || !rename($landing,$backup.'/landing-original.html')) throw new RuntimeException('Cannot switch landing');
        $moved=true;
        bootstrapHttpCheck($stage,$files);
        $receipt=json_encode(['version'=>1,'target'=>$target,'backup'=>basename($backup),'public_files'=>array_map(static fn($s)=>hash('sha256',$s),$files)],JSON_THROW_ON_ERROR);
        $tmp=$backup.'/installed.tmp';
        if (file_put_contents($tmp,$receipt,LOCK_EX)!==strlen($receipt) || !chmod($tmp,0600) || !link($tmp,$marker)) throw new RuntimeException('Cannot record installed release');
    } catch (Throwable $e) {
        // Restore only the files this bootstrap owns. Database remains for manual recovery.
        $ok=true;
        if ($moved) {
            $ok=!file_exists($landing) && !is_link($landing) && link($backup.'/landing-original.html',$landing);
        }
        foreach ($created as $name) {
            $path=$public.'/'.$name;
            if (is_link($path) || !is_file($path) || hash_file('sha256',$path)!==hash('sha256',$files[$name]) || !unlink($path)) $ok=false;
        }
        throw new RuntimeException($ok?'Publication failed; landing restored; database recovery required':'Publication failed; manual public and database recovery required',0,$e);
    }
}
