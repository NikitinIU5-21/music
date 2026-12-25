<?php
declare(strict_types=1);
require_once __DIR__.'/reg-apply-guard.php';
require_once __DIR__.'/reg-stage-release.php';
require_once __DIR__.'/reg-deployment-lock.php';
require_once __DIR__.'/reg-bootstrap-backup.php';
require_once __DIR__.'/reg-bootstrap-migrate.php';
require_once __DIR__.'/reg-bootstrap-publish.php';

try {
    if (PHP_SAPI!=='cli' || $argc!==4) throw new RuntimeException('Invalid invocation');
    [$script,$report,$target,$digest]=$argv;
    $home=realpath(getenv('HOME'));
    $source=dirname(__DIR__);
    $private=$home.'/myvocaldiary-private';
    if ($home!=='/var/www/u3753675/data' || realpath($private)!==$private || (fileperms($private)&0777)!==0700 || !str_starts_with($source,$private.'/incoming-')) throw new RuntimeException('Unexpected deployment location');
    $path=$private.'/app-config.php';
    if (is_link($path) || !is_file($path) || (fileperms($path)&0777)!==0600) throw new RuntimeException('Unsafe configuration');
    $config=require $path;
    if (($config['registrationEnabled']??null)!==false) throw new RuntimeException('Registration must remain disabled');
    require $source.'/vendor/autoload.php';
    $pdo=\MyVocalDiary\Database::connect($config['database']);
    withDeploymentLock($pdo,$home,function() use ($pdo,$home,$source,$target,$report,$digest) {
        $baseline=verifyApprovedBootstrap($pdo,$home,$source,$target,$report,$digest);
        $approved=json_decode(file_get_contents($report.'/release.json'),true,512,JSON_THROW_ON_ERROR);
        // Verify collision and input assets before any database mutation.
        $public=$home.'/www/myvocaldiary.ru';
        foreach (bootstrapPublicFiles($source,$target) as $name=>$raw) {
            if (file_exists($public.'/'.$name)||is_link($public.'/'.$name)) throw new RuntimeException('Public destination occupied');
        }
        $stage=stageVerifiedRelease($source,$home,$approved);
        $backup=createBootstrapBackup($pdo,$home,$baseline,$target);
        echo "BACKUP_VERIFIED ".basename($backup).PHP_EOL;
        $count=migrateBootstrap($pdo,$stage,$approved['migrations'],$backup);
        echo "MIGRATIONS_APPLIED ".$count.PHP_EOL;
        publishBootstrap($home,$stage,$target,$backup,$baseline);
        echo "BOOTSTRAP_APPLIED ".$target.PHP_EOL;
    });
} catch (Throwable $e) {
    // Do not leak credentials, SQL or stack traces to CI.
    fwrite(STDERR,"BOOTSTRAP_APPLY_FAILED: inspect private backup, migration journal and installed marker; do not retry automatically\n");
    exit(1);
}
