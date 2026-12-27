<?php
declare(strict_types=1);

use SharedPlatform\MaintenanceBarrier\FilesystemMaintenanceGate;

/**
 * Creates the first-install gate only when both control files are absent.
 * An incomplete or closed existing gate is never repaired or reopened here.
 * Authorization is scoped to the exact, workflow-approved Bootstrap Preview.
 */
function bootstrapMaintenanceGate(PDO $pdo,string $home,string $private,string $target,string $approvedDigest): array {
    $syntheticHome=getenv('CI')==='true'&&getenv('MVD_SYNTHETIC_TEST_ONLY')==='yes'
        &&str_starts_with($home,rtrim(sys_get_temp_dir(),'/').'/mvd-bootstrap-gate-test-');
    if(($home!=='/var/www/u3753675/data'&&!$syntheticHome)||realpath($private)!==$private||is_link($private)||(fileperms($private)&0777)!==0700
        ||!preg_match('/\\A[a-f0-9]{40}\\z/D',$target)||!preg_match('/\\A[a-f0-9]{64}\\z/D',$approvedDigest)) {
        throw new RuntimeException('Invalid Bootstrap maintenance scope');
    }
    $root=$private.'/maintenance-gate';
    if(!file_exists($root)&&!is_link($root)&&!mkdir($root,0700))throw new RuntimeException('Cannot create private maintenance gate root');
    if(is_link($root)||realpath($root)!==$root||!is_dir($root)||(fileperms($root)&0777)!==0700)throw new RuntimeException('Unsafe maintenance gate root');

    $initializeId=substr(hash('md5',"mvd-bootstrap-gate-init-v1\\0".$target."\\0".$approvedDigest),0,32);
    $operationId=substr(hash('md5',"mvd-bootstrap-gate-apply-v1\\0".$target."\\0".$approvedDigest),0,32);
    $closeId=substr(hash('md5',"mvd-bootstrap-gate-smoke-failure-v1\\0".$target."\\0".$approvedDigest),0,32);
    $initializeDigest=hash('sha256',"mvd-bootstrap-gate-initialize-v1\\0".$target."\\0".$approvedDigest);
    $authorize=static function(array $request)use($initializeId,$initializeDigest,$operationId,$closeId,$approvedDigest):bool {
        if(($request['applicationId']??null)!=='myvocaldiary')return false;
        $action=$request['action']??null;
        if(($request['operationId']??null)===$initializeId) {
            return ($request['purpose']??null)==='initialize'
                &&hash_equals($initializeDigest,(string)($request['approvalDigest']??''))
                &&in_array($action,['maintenance.gate.provision','maintenance.gate.reopen'],true);
        }
        return in_array($request['operationId']??null,[$operationId,$closeId],true)
            &&($request['purpose']??null)==='ddl'
            &&hash_equals($approvedDigest,(string)($request['approvalDigest']??''))
            &&in_array($action,['maintenance.gate.begin','maintenance.gate.recover','maintenance.gate.reopen'],true);
    };
    $gate=new FilesystemMaintenanceGate($root,'myvocaldiary',$authorize);
    $prefix=$root.'/maintenance-'.hash('sha256','myvocaldiary');
    $lockExists=@lstat($prefix.'.lock')!==false;
    $stateExists=@lstat($prefix.'.state')!==false;
    if(!$lockExists&&!$stateExists) {
        $gate->provision($initializeId,$initializeDigest);
        $baseline=bootstrapPreview($pdo,$home);
        $gate->reopen($initializeId,$initializeDigest,static fn(array $state):bool=>
            ($state['purpose']??null)==='initialize'
            &&$baseline===['baseline'=>'BOOTSTRAP','public_files'=>[],'table_count'=>0,'backup_required'=>false]
        );
    } elseif(!$lockExists||!$stateExists) {
        throw new RuntimeException('Incomplete maintenance gate; explicit recovery required');
    }
    return ['gate'=>$gate,'operationId'=>$operationId,'closeOperationId'=>$closeId,'root'=>$root];
}

/** Pre-open verification uses only local files and the existing PDO; no HTTP request is made while closed. */
function verifyBootstrapPublishedState(PDO $pdo,string $home,string $stage,string $target,array $plan,array $config,string $gateRoot): bool {
    if($pdo->query('SELECT DATABASE()')->fetchColumn()!=='u3753675_myvocaldiary')return false;
    $history=inspectMigrationJournal($pdo,$plan);
    if($history['bootstrap']||$history['pending']!==[])return false;

    $runtimePath=$home.'/myvocaldiary-private/app-config-runtime.php';
    if(is_link($runtimePath)||!is_file($runtimePath)||(fileperms($runtimePath)&0777)!==0600)return false;
    $runtime=require $runtimePath;
    if(!is_array($runtime)||($runtime['applicationId']??null)!=='myvocaldiary'
        ||($runtime['registrationEnabled']??null)!==true
        ||($runtime['liveRegistrationUi']??null)!==true
        ||($runtime['legalDocumentsPublished']??null)!==true
        ||($runtime['maintenanceGateRoot']??null)!==$gateRoot)return false;

    $markerPath=$home.'/myvocaldiary-private/installed-release.json';
    if(is_link($markerPath)||!is_file($markerPath)||(fileperms($markerPath)&0777)!==0600)return false;
    $marker=json_decode((string)file_get_contents($markerPath),true,32,JSON_THROW_ON_ERROR);
    if(($marker['version']??null)!==1||($marker['target']??null)!==$target)return false;

    $expected=bootstrapPublicFiles($stage,$target);
    $hashes=[];
    foreach($expected as $name=>$bytes)$hashes[$name]=hash('sha256',$bytes);
    ksort($hashes,SORT_STRING);
    $recorded=$marker['public_files']??null;
    if(!is_array($recorded))return false;
    ksort($recorded,SORT_STRING);
    if($recorded!==$hashes)return false;
    $public=$home.'/www/myvocaldiary.ru';
    if(realpath($public)!==$public||is_link($public)||!is_dir($public))return false;
    $names=array_values(array_diff(scandir($public)?:[],['.','..']));
    $expectedNames=array_keys($hashes);
    sort($names,SORT_STRING);
    sort($expectedNames,SORT_STRING);
    if($names!==$expectedNames)return false;
    foreach($hashes as $name=>$digest) {
        $path=$public.'/'.$name;
        if(is_link($path)||!is_file($path)||!hash_equals($digest,(string)hash_file('sha256',$path)))return false;
    }

    $documents=(new \SharedPlatform\Consent\DocumentRegistry($pdo,'myvocaldiary'))->current();
    $byType=[];
    foreach($documents as $document)$byType[$document['document_type']]=$document;
    $legalRoot=$config['legalDocumentDirectory']??null;
    if(!is_string($legalRoot)||is_link($legalRoot)||realpath($legalRoot)!==$legalRoot)return false;
    foreach(MVD_BOOTSTRAP_LEGAL_HASHES as $type=>$digest) {
        $document=$byType[$type]??null;
        if(!is_array($document)||($document['document_version']??null)!==MVD_BOOTSTRAP_LEGAL_VERSION
            ||!hash_equals($digest,(string)($document['document_digest']??'')))return false;
        $path=$legalRoot.'/'.$type.'/'.MVD_BOOTSTRAP_LEGAL_VERSION.'.txt';
        if(is_link($path)||!is_file($path)||(fileperms($path)&0777)!==0600
            ||!hash_equals($digest,(string)hash_file('sha256',$path)))return false;
    }
    return true;
}


/** First-install Preview may run before provisioning; once the root exists, admission is mandatory. */
function withBootstrapPreviewAdmission(PDO $pdo,string $home,string $private,Closure $work): mixed {
    $root=$private.'/maintenance-gate';
    if(!file_exists($root)&&!is_link($root))return $work();
    if(is_link($root)||realpath($private)!==$private||realpath($root)!==$root||(fileperms($private)&0777)!==0700) {
        throw new RuntimeException('Unsafe Bootstrap Preview maintenance root');
    }
    $gate=new FilesystemMaintenanceGate($root,'myvocaldiary',static fn(array $request):bool=>false);
    return $gate->withRuntime($work);
}
