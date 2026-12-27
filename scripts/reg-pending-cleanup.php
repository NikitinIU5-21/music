<?php
declare(strict_types=1);

if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
require __DIR__.'/../vendor/autoload.php';

$options=array_slice($argv,1);
$apply=in_array('--apply',$options,true);
$batch=100;
foreach($options as $option){
    if(str_starts_with($option,'--batch=')){
        $value=substr($option,8);
        if(!preg_match('/\A[1-9][0-9]{0,2}\z/D',$value)){fwrite(STDERR,"Invalid batch size\n");exit(2);}
        $batch=(int)$value;
    }elseif($option!=='--apply'&&$option!=='--preview'){
        fwrite(STDERR,"Usage: php scripts/reg-pending-cleanup.php [--preview|--apply] [--batch=100]\n");
        exit(2);
    }
}
$path=getenv('MVD_PRIVATE_CONFIG');
if(!$path||!is_file($path)){fwrite(STDERR,"Private config unavailable\n");exit(2);}
$config=require $path;
if(($config['applicationId']??null)!=='myvocaldiary'){fwrite(STDERR,"Unexpected application scope\n");exit(2);}
try {
    \MyVocalDiary\RuntimeAdmission::withRuntime($config, static function() use ($config,$apply,$batch): void {
$pdo=\MyVocalDiary\Database::connect($config['database']);
$cutoff=2592000;
$q=$pdo->prepare("SELECT COUNT(*) FROM shared_auth_accounts a WHERE a.application_id=? AND a.status='pending' AND a.created_at<=UNIX_TIMESTAMP()-? AND NOT EXISTS (SELECT 1 FROM shared_auth_contacts c WHERE c.application_id=a.application_id AND c.subject_id=a.subject_id AND c.verified_at IS NOT NULL)");
$q->execute([$config['applicationId'],$cutoff]);
$eligible=(int)$q->fetchColumn();
echo "application=myvocaldiary retention_days=30 eligible_pending_accounts={$eligible} batch={$batch} mode=".($apply?'apply':'preview').PHP_EOL;
if(!$apply){echo "Preview only. No data changed. Use --apply after backup and acceptance.\n";exit(0);}
$cleanup=new \SharedPlatform\Auth\PdoRegistrationCleanup($pdo);
$expired=$cleanup->purgeExpired($config['applicationId'],$batch);
$pending=$cleanup->purgeAbandonedPending($config['applicationId'],$cutoff,$batch,static function(\PDO $db,string $app,string $subject):bool{
    $q=$db->prepare('DELETE FROM mvd_registration_profiles WHERE application_id=? AND subject_id=?');
    $q->execute([$app,$subject]);
    return true;
});
echo 'expired_claims='.($expired['claims']??0).' expired_onboarding='.($expired['onboarding']??0).' pending_accounts='.$pending['accounts'].PHP_EOL;
    });
} catch (Throwable $e) {
    fwrite(STDERR,"Runtime operation unavailable\n"); exit(1);
}
