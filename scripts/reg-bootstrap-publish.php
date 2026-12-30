<?php
declare(strict_types=1);
require_once __DIR__.'/reg-public-entrypoints.php';
require_once __DIR__.'/reg-bootstrap-legal.php';

function bootstrapPublicFiles(string $stage,string $target,?array $names=null): array {
    $files=publicEntrypoints($target);
    foreach(['registration-client.js','registration-ui.js','registration.html','students.html','calendar.html','student.html','student-ui.js'] as $name){
        if ($names!==null && !in_array($name,$names,true)) continue;
        if ($names===null && !is_file($stage.'/public/'.$name) && str_contains($stage,'fixture')) continue;
        $raw=file_get_contents($stage.'/public/'.$name);
        if(!is_string($raw)||$raw==='')throw new RuntimeException('Missing production public asset: '.$name);
        $files[$name]=$raw;
    }
    return $files;
}

function bootstrapHttpCheck(array $files): void {
    $base='https://myvocaldiary.ru/';
    $ctx=stream_context_create(['http'=>['timeout'=>20,'ignore_errors'=>true,'follow_location'=>0,'header'=>"Cache-Control: no-cache\r\n"],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
    $get=static function(string $url)use($ctx):array{
        $body=@file_get_contents($url,false,$ctx,0,2*1024*1024);
        return [$http_response_header[0]??'', $body];
    };
    foreach(['','index.php'] as $route){
        [$status,$body]=$get($base.$route.'?bootstrap_check='.bin2hex(random_bytes(8)));
        if(!preg_match('~^HTTP/\\S+ 200(?: |$)~',$status)||!is_string($body)
            ||!str_contains($body,'data-live-registration="true"')
            ||!str_contains($body,'id="registration-form"')
            ||str_contains($body,'Прототип интерфейса')
            ||str_contains($body,'Демонстрационный')
            ||str_contains($body,'Продолжить регистрацию')
            ||!str_contains($body,'registration-ui.js'))throw new RuntimeException('Live homepage verification failed');
    }
    foreach(array_filter(array_keys($files),static fn($name)=>!str_ends_with($name,'.php')) as $name){
        [$status,$body]=$get($base.$name.'?bootstrap_check='.bin2hex(random_bytes(8)));
        if(!preg_match('~^HTTP/\\S+ 200(?: |$)~',$status)||$body!==$files[$name])throw new RuntimeException('Public asset verification failed: '.$name);
    }
    [$status,$body]=$get($base.'register.php?bootstrap_check='.bin2hex(random_bytes(8)));
    if(!preg_match('~^HTTP/\\S+ 200(?: |$)~',$status)||!is_string($body))throw new RuntimeException('Registration API unavailable');
    $payload=json_decode($body,true);
    if(!is_array($payload)||($payload['scope']??null)!=='guest')throw new RuntimeException('Registration API response mismatch');
    // Installed releases can legitimately enable email/Telegram/account features.
    // Verify safe JSON boolean types instead of enforcing bootstrap-only disabled flags.
    foreach(['emailDeliveryEnabled','telegramEnabled','accountDeletionRequestsEnabled'] as $flag){
        if(!is_bool($payload[$flag]??null))throw new RuntimeException('Registration API feature state mismatch');
    }
    foreach(MVD_BOOTSTRAP_LEGAL_HASHES as $type=>$expected){
        if(($payload['documentVersions'][$type]??null)!==MVD_BOOTSTRAP_LEGAL_VERSION)throw new RuntimeException('Registration API legal version mismatch: '.$type);
    }
    foreach(MVD_BOOTSTRAP_LEGAL_HASHES as $type=>$expected){
        [$status,$bytes]=$get($base.'legal.php?'.http_build_query(['type'=>$type,'version'=>MVD_BOOTSTRAP_LEGAL_VERSION]).'&bootstrap_check='.bin2hex(random_bytes(8)));
        if(!preg_match('~^HTTP/\\S+ 200(?: |$)~',$status)||!is_string($bytes)||!hash_equals($expected,hash('sha256',$bytes)))throw new RuntimeException('Public legal document verification failed: '.$type);
    }
}

function publishBootstrap(string $home,string $stage,string $target,array $baseline): void {
    if($home!=='/var/www/u3753675/data')throw new RuntimeException('Unexpected home');
    $public=$home.'/www/myvocaldiary.ru';
    $private=$home.'/myvocaldiary-private';
    if(realpath($public)!==$public||realpath($private)!==$private||is_link($public)||is_link($private))throw new RuntimeException('Unsafe publication root');
    if(($baseline['public_files']??null)!==[]||($baseline['backup_required']??null)!==false)throw new RuntimeException('Unexpected clean baseline');
    if(array_values(array_diff(scandir($public)?:[],['.','..']))!==[])throw new RuntimeException('Public destination is not empty');
    $runtime=$private.'/app-config-runtime.php';
    if(is_link($runtime)||!is_file($runtime)||(fileperms($runtime)&0777)!==0600)throw new RuntimeException('Runtime gates are not installed safely');
    $files=bootstrapPublicFiles($stage,$target);
    foreach($files as $name=>$raw){
        if(!preg_match('~^[a-zA-Z0-9._/-]+$~D',$name)||str_starts_with($name,'/')||preg_match('~(^|/)\\.{1,2}(/|$)~',$name))throw new RuntimeException('Unsafe public path');
        if(file_exists($public.'/'.$name)||is_link($public.'/'.$name))throw new RuntimeException('Public destination occupied');
    }
    $temp=$stage.'/.bootstrap-publication';
    if(file_exists($temp)||is_link($temp)||!mkdir($temp,0700))throw new RuntimeException('Cannot create publication staging');
    $created=[];
    $marker=$private.'/installed-release.json';
    if(file_exists($marker)||is_link($marker))throw new RuntimeException('Installed marker exists');
    try{
        foreach($files as $name=>$raw){
            $path=$temp.'/'.$name;
            if(!is_dir(dirname($path))&&!mkdir(dirname($path),0700,true))throw new RuntimeException('Cannot prepare public path');
            $handle=fopen($path,'x');
            if(!$handle)throw new RuntimeException('Cannot stage public asset');
            try{
                if(fwrite($handle,$raw)!==strlen($raw)||!fflush($handle))throw new RuntimeException('Cannot write public asset');
            }finally{fclose($handle);}
            if(!chmod($path,0644)||hash_file('sha256',$path)!==hash('sha256',$raw))throw new RuntimeException('Staged public asset mismatch');
        }
        foreach($files as $name=>$raw){
            if(!link($temp.'/'.$name,$public.'/'.$name))throw new RuntimeException('Cannot publish public asset');
            $created[]=$name;
        }
        bootstrapHttpCheck($files);
        $receipt=json_encode(['version'=>1,'target'=>$target,'public_files'=>array_map(static fn($s)=>hash('sha256',$s),$files),'legal_document_version'=>MVD_BOOTSTRAP_LEGAL_VERSION],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        $tmp=$private.'/installed-release.tmp';
        $handle=fopen($tmp,'x');
        if(!$handle)throw new RuntimeException('Cannot write installed marker');
        try{if(fwrite($handle,$receipt)!==strlen($receipt)||!fflush($handle))throw new RuntimeException('Cannot write installed marker');}finally{fclose($handle);}
        if(!chmod($tmp,0600)||!link($tmp,$marker))throw new RuntimeException('Cannot publish installed marker');
        unlink($tmp);
    }catch(Throwable $e){
        $ok=true;
        foreach($created as $name){
            $path=$public.'/'.$name;
            if(is_link($path)||!is_file($path)||hash_file('sha256',$path)!==hash('sha256',$files[$name])||!unlink($path))$ok=false;
        }
        throw new RuntimeException($ok?'Bootstrap publication failed; database and legal registry require explicit clean reinitialization':'Bootstrap publication failed; manual public cleanup and database reinitialization required',0,$e);
    }finally{
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($it as $file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}
        rmdir($temp);
    }
}
