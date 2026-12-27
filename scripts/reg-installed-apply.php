<?php
declare(strict_types=1);
require_once __DIR__.'/reg-stage-release.php';
require_once __DIR__.'/reg-deployment-lock.php';
require_once __DIR__.'/reg-migration-journal.php';
require_once __DIR__.'/reg-installed-publish.php';

function approvedInstalledPackage(string $report,string $source,string $target,string $baseline,string $digest): array {
    if (!preg_match('/^[a-f0-9]{40}$/D',$target) || !preg_match('/^[a-f0-9]{40}$/D',$baseline) || $target===$baseline || !preg_match('/^[a-f0-9]{64}$/D',$digest)) throw new RuntimeException('Invalid approval');
    $sums='';
    foreach (['release.json','baseline.json','bundle.tar.gz'] as $name) {
        $path=$report.'/'.$name;
        if (!is_file($path) || is_link($path)) throw new RuntimeException('Missing report');
        $sums.=hash_file('sha256',$path)."  ".$name."\n";
    }
    if (!installedHash($report.'/SHA256SUMS',$digest) || file_get_contents($report.'/SHA256SUMS')!==$sums) throw new RuntimeException('Approval mismatch');
    $release=json_decode(file_get_contents($report.'/release.json'),true,512,JSON_THROW_ON_ERROR);
    $inventory=json_decode(file_get_contents($report.'/baseline.json'),true,512,JSON_THROW_ON_ERROR);
    if ($release!==releasePlan($source,$baseline,$target)) throw new RuntimeException('Release mismatch');
    if (($inventory['baseline']??null)!==$baseline || ($inventory['table_count']??null)!==27 || ($inventory['pending']??null)!==[] || ($inventory['backup_required']??null)!==true) throw new RuntimeException('Not a code-only Preview');
    return [$release,$inventory];
}

/**
 * Code-only Apply preserves the production configuration byte-for-byte.
 * The live UI gate was introduced after some installations were configured;
 * an absent key has the same safe meaning as false. Required backend/legal
 * gates remain strict booleans. If the optional UI key exists, it must be bool.
 */
function validateInstalledApplyConfig(array $config): void {
    if (($config['applicationId']??null)!=='myvocaldiary') throw new RuntimeException('Invalid application config');
    foreach (['registrationEnabled','legalDocumentsPublished'] as $flag) {
        if (!is_bool($config[$flag]??null)) throw new RuntimeException('Invalid required feature flag types');
    }
    if (array_key_exists('liveRegistrationUi',$config) && !is_bool($config['liveRegistrationUi'])) {
        throw new RuntimeException('Invalid optional live UI flag type');
    }
}

function requireInstalledInventory(PDO $pdo,string $home,string $baseline,array $plan,array $approved): void {
    $history=inspectMigrationJournal($pdo,$plan);
    $actual=['baseline'=>$baseline,'public_files'=>installedFiles($home,$baseline),
        'table_count'=>count($pdo->query('SHOW TABLES')->fetchAll()),'pending'=>array_column($history['pending'],'id'),'backup_required'=>true];
    if ($history['bootstrap'] || $actual!==$approved || $history['pending']!==[]) throw new RuntimeException('Installed inventory or journal changed');
}
if (realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__) {
    $phase='APPROVAL';
    try {
        if (PHP_SAPI!=='cli' || $argc!==6) throw new RuntimeException('Invalid invocation');
        [, $report,$source,$target,$baseline,$digest]=$argv;
        $home=realpath(getenv('HOME'));
        $private=$home.'/myvocaldiary-private';
        $incoming=dirname(__DIR__);
        if ($home!=='/var/www/u3753675/data' || realpath($private)!==$private || (fileperms($private)&0777)!==0700
            || !str_starts_with($incoming,$private.'/incoming-installed-') || realpath($incoming)!==$incoming
            || $report!==$incoming.'/report' || $source!==$incoming.'/source') throw new RuntimeException('Unexpected deployment root');
        [$approved,$inventory]=approvedInstalledPackage($report,$source,$target,$baseline,$digest);
        $phase='CONFIGURATION';
        $basePath=$private.'/app-config.php';
        $runtimePath=$private.'/app-config-runtime.php';
        foreach([$basePath,$runtimePath] as $path){
            if(is_link($path)||!is_file($path)||(fileperms($path)&0777)!==0600)throw new RuntimeException('Unsafe configuration');
        }
        $baseHash=hash_file('sha256',$basePath);
        $runtimeHash=hash_file('sha256',$runtimePath);
        $config=require $runtimePath;
        validateInstalledApplyConfig($config);
        $guard=static function()use($basePath,$runtimePath,$baseHash,$runtimeHash):void{
            if(!installedHash($basePath,$baseHash)||!installedHash($runtimePath,$runtimeHash)
                ||(fileperms($basePath)&0777)!==0600||(fileperms($runtimePath)&0777)!==0600)throw new RuntimeException('Configuration drift');
        };
        $db=$config['database'];
        if(!is_string($db['dsn']??null)||!str_starts_with($db['dsn'],'mysql:'))throw new RuntimeException('Invalid database config');
        $phase='LOCK_OR_INVENTORY';
        \\MyVocalDiary\\RuntimeAdmission::withRuntime($config,static function()use($db,$home,$private,$source,$target,$baseline,$approved,$inventory,$guard,&$phase):void{
            $pdo=new PDO($db['dsn'],$db['user'],$db['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
            withDeploymentLock($pdo,$home,function()use($pdo,$home,$private,$source,$target,$baseline,$approved,$inventory,$guard,&$phase){
                $pdo->exec('START TRANSACTION READ ONLY');
                try{
                    $guard();
                    if(migrationPlan($private.'/releases/'.$baseline)!==$approved['migrations'])throw new RuntimeException('Migration plan changed');
                    requireInstalledInventory($pdo,$home,$baseline,$approved['migrations'],$inventory);
                    $phase='STAGING';
                    $stage=stageVerifiedRelease($source,$home,$approved,$baseline);
                    requireInstalledInventory($pdo,$home,$baseline,$approved['migrations'],$inventory);
                    $phase='PUBLICATION';
                    publishInstalled($home,$stage,$target,$baseline,$inventory['public_files'],static function(string $stage,array $files):void{bootstrapHttpCheck($files);},$guard);
                    $phase='COMMITTED';
                    $guard();
                    $published=bootstrapPublicFiles($stage,$target);
                    $expectedHashes=array_map(static fn($v)=>hash('sha256',$v),$published);
                    ksort($expectedHashes);
                    if(installedFiles($home,$target)!==$expectedHashes)throw new RuntimeException('Committed inventory mismatch');
                }finally{$pdo->exec('ROLLBACK');}
            });
        });
        echo "INSTALLED_CODE_APPLIED ".$target.PHP_EOL;
    } catch (Throwable $e) {
        $message=$e->getMessage();
        $detail=in_array($message,['PUBLICATION_ROLLED_BACK','PUBLICATION_RECOVERY_REQUIRED'],true)?' '.$message:'';
        fwrite(STDERR,"INSTALLED_APPLY_FAILED ".$phase.$detail."; inspect marker and public hashes; do not retry automatically\n");
        exit(1);
    }
}
