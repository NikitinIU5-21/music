<?php
declare(strict_types=1);
require __DIR__.'/reg-release-plan.php';
require __DIR__.'/reg-bootstrap-publish.php';
$root = dirname(__DIR__);
$target = str_repeat('a',40);
$a = releasePlan($root,'BOOTSTRAP',$target);
$b = releasePlan($root,'BOOTSTRAP',$target);
if ($a !== $b || count($a['migrations']) !== 17 || !isset($a['files']['composer.lock'],$a['files']['public/index.php'],$a['files']['scripts/reg-migrations.json'],$a['files']['prototype/registration/index.html'],$a['files']['scripts/reg-bootstrap-apply.php'])) {
    throw new RuntimeException('Invalid release manifest');
}
try {
    releasePlan($root,'invalid',$target);
    throw new LogicException('Invalid baseline accepted');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Invalid release identifiers') throw $e;
}
$tmp=sys_get_temp_dir().'/mvd-package-'.bin2hex(random_bytes(12));
if (!mkdir($tmp,0700)) throw new RuntimeException('Cannot create fixture');
try {
    foreach ($a['files'] as $name=>$hash) {
        if (in_array('.git',explode('/',$name),true)) throw new RuntimeException('Git metadata included');
        $dest=$tmp.'/'.$name;
        if (!is_dir(dirname($dest)) && !mkdir(dirname($dest),0700,true)) throw new RuntimeException('Cannot create fixture path');
        if (!copy($root.'/'.$name,$dest) || hash_file('sha256',$dest)!==$hash) throw new RuntimeException('Copy mismatch');
    }
    if (releasePlan($tmp,'BOOTSTRAP',$target)!==$a) throw new RuntimeException('Packaged release not reproducible');
    $public=bootstrapPublicFiles($tmp,$target);
    if (array_keys($public)!==['index.php','register.php','legal.php','telegram-webhook.php','registration-client.js','registration-ui.js']
        || !str_contains($public['index.php'],$target.'/public/index.php')) throw new RuntimeException('Public allowlist mismatch');
    file_put_contents($tmp.'/public/registration-client.js','tampered');
    if (releasePlan($tmp,'BOOTSTRAP',$target)===$a) throw new RuntimeException('Tampered package accepted');
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) {
        if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname());
    }
    rmdir($tmp);
}
echo "RELEASE_PLAN_TEST_OK\n";
