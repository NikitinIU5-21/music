<?php
declare(strict_types=1);
require_once __DIR__.'/reg-apply-guard.php';
require_once __DIR__.'/reg-stage-release.php';
require_once __DIR__.'/reg-deployment-lock.php';
require_once __DIR__.'/reg-bootstrap-legal.php';
require_once __DIR__.'/reg-bootstrap-migrate.php';
require_once __DIR__.'/reg-bootstrap-publish.php';
require_once __DIR__.'/reg-bootstrap-gate.php';

function installBootstrapRuntimeConfig(string $source,string $private): void {
    $target=$private.'/app-config-runtime.php';
    $tmp=$private.'/app-config-runtime.tmp';
    if(file_exists($target)||is_link($target)||file_exists($tmp)||is_link($tmp))throw new RuntimeException('Runtime config already exists');
    $input=$source.'/scripts/reg-bootstrap-runtime-config.php';
    if(is_link($input)||!is_file($input))throw new RuntimeException('Runtime config template missing');
    if(!copy($input,$tmp)||!chmod($tmp,0600)||hash_file('sha256',$tmp)!==hash_file('sha256',$input)||!rename($tmp,$target))throw new RuntimeException('Cannot install runtime config');
}

try{
    if(PHP_SAPI!=='cli'||$argc!==4)throw new RuntimeException('Invalid invocation');
    [$script,$report,$target,$digest]=$argv;
    $home=realpath(getenv('HOME'));
    $source=dirname(__DIR__);
    $private=$home.'/myvocaldiary-private';
    if($home!=='/var/www/u3753675/data'||realpath($private)!==$private||(fileperms($private)&0777)!==0700||!str_starts_with($source,$private.'/incoming-'))throw new RuntimeException('Unexpected deployment location');
    $path=$private.'/app-config.php';
    if(is_link($path)||!is_file($path)||(fileperms($path)&0777)!==0600)throw new RuntimeException('Unsafe configuration');
    $config=require $path;
    if(($config['applicationId']??null)!=='myvocaldiary'
        ||($config['emailDeliveryEnabled']??null)!==false
        ||($config['telegramEnabled']??null)!==false
        ||($config['accountDeletionRequestsEnabled']??null)!==false)throw new RuntimeException('Unexpected Bootstrap feature configuration');
    assertApprovedBootstrapLegalDocuments($config);
    require $source.'/vendor/autoload.php';
    $pdo=\MyVocalDiary\Database::connect($config['database']);
    // The application-wide gate is always acquired before deployment.lock and MySQL GET_LOCK.
    $gateContext=bootstrapMaintenanceGate($pdo,$home,$private,$target,$digest);
    /** @var \\SharedPlatform\\MaintenanceBarrier\\FilesystemMaintenanceGate $gate */
    $gate=$gateContext['gate'];
    $operationId=$gateContext['operationId'];
    $gateRoot=$gateContext['root'];
    $gate->withMaintenance($operationId,'ddl',$digest,function()use($pdo,$home,$private,$source,$target,$report,$digest,$config,$gateRoot){
        withDeploymentLock($pdo,$home,function()use($pdo,$home,$private,$source,$target,$report,$digest,$config,$gateRoot){
            $baseline=verifyApprovedBootstrap($pdo,$home,$source,$target,$report,$digest);
            $approved=json_decode(file_get_contents($report.'/release.json'),true,512,JSON_THROW_ON_ERROR);
            $public=$home.'/www/myvocaldiary.ru';
            foreach(bootstrapPublicFiles($source,$target) as $name=>$raw){
                if(file_exists($public.'/'.$name)||is_link($public.'/'.$name))throw new RuntimeException('Public destination occupied');
            }
            $stage=stageVerifiedRelease($source,$home,$approved);
            $count=migrateBootstrap($pdo,$stage,$approved['migrations']);
            echo "MIGRATIONS_APPLIED ".$count.PHP_EOL;
            publishBootstrapLegalDocuments($pdo,$config);
            echo "LEGAL_DOCUMENTS_PUBLISHED ".MVD_BOOTSTRAP_LEGAL_VERSION.PHP_EOL;
            installBootstrapRuntimeConfig($source,$private);
            try{
                // The gate is closed here: verify local publication only, not HTTP routes.
                publishBootstrap($home,$stage,$target,$baseline,false);
            }catch(Throwable $e){
                $runtime=$private.'/app-config-runtime.php';
                if(is_file($runtime)&&!is_link($runtime))unlink($runtime);
                throw $e;
            }
        });
    });

    // Reopen only after DB journal, legal registry/files, runtime config, marker and public hashes verify.
    $stage=$private.'/releases/'.$target;
    $plan=migrationPlan($stage);
    $gate->reopen($operationId,$digest,static fn(array $state):bool=>
        ($state['purpose']??null)==='ddl'
        &&verifyBootstrapPublishedState($pdo,$home,$stage,$target,$plan,$config,$gateRoot)
    );

    // HTTP smoke must run after reopening because every DB-backed route holds a shared lease.
    try{
        bootstrapHttpCheck(bootstrapPublicFiles($stage,$target));
    }catch(Throwable $e){
        $closeId=$gateContext['closeOperationId'];
        try{
            $gate->withMaintenance($closeId,'ddl',$digest,static function():void{
                throw new RuntimeException('Post-open HTTP verification failed; maintenance gate intentionally left closed');
            });
        }catch(Throwable $closeFailure){
            if($closeFailure->getMessage()!=='Post-open HTTP verification failed; maintenance gate intentionally left closed'){
                throw new RuntimeException('Bootstrap HTTP verification failed and gate closure could not be confirmed',0,$closeFailure);
            }
        }
        throw $e;
    }
    echo "BOOTSTRAP_APPLIED ".$target.PHP_EOL;
    echo "REGISTRATION_ENABLED YES".PHP_EOL;
    echo "LIVE_REGISTRATION_UI_ENABLED YES".PHP_EOL;
    echo "LEGAL_DOCUMENTS_PUBLISHED YES".PHP_EOL;

}catch(Throwable $e){
    fwrite(STDERR,"BOOTSTRAP_APPLY_FAILED: inspect migration journal and installed marker; do not retry automatically\n");
    exit(1);
}
