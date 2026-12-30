<?php
declare(strict_types=1);
require __DIR__.'/reg-release-plan.php';
require __DIR__.'/reg-installed-preview.php';
require __DIR__.'/reg-bootstrap-publish.php';
$root = dirname(__DIR__);
$target = str_repeat('a',40);
$a = releasePlan($root,'BOOTSTRAP',$target);
$b = releasePlan($root,'BOOTSTRAP',$target);
if ($a !== $b || count($a['migrations']) !== 23 || !isset($a['files']['composer.lock'],$a['files']['public/index.php'],$a['files']['public/registration.html'],$a['files']['public/students.html'],$a['files']['database/mysql/002_teacher_students.sql'],$a['files']['database/mysql/003_teacher_lessons.sql'],$a['files']['database/mysql/004_student_connections.sql'],$a['files']['database/mysql/005_teacher_week.sql'],$a['files']['database/mysql/006_teacher_exceptions.sql'],$a['files']['database/mysql/007_booking_status.sql'],$a['files']['public/calendar.html'],$a['files']['scripts/reg-migrations.json'],$a['files']['scripts/reg-bootstrap-apply.php'],$a['files']['docs/legal-published/terms.txt'],$a['files']['docs/legal-published/privacy.txt'],$a['files']['docs/legal-published/personal_data_consent.txt'],$a['files']['docs/legal-published/cookies.txt']) || isset($a['files']['prototype/registration/index.html'],$a['files']['docs/legal-drafts/terms.txt'])) {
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
    if (array_keys($public)!==['index.php','register.php','legal.php','telegram-webhook.php','registration-client.js','registration-ui.js','registration.html','students.html','calendar.html','student.html','student-ui.js']
        || !str_contains($public['index.php'],$target.'/public/index.php')) throw new RuntimeException('Public allowlist mismatch');
    $home=realpath($tmp).'/fixture';
    $private=$home.'/myvocaldiary-private';
    $web=$home.'/www/myvocaldiary.ru';
    $source=$private.'/releases/'.$target.'/public';
    mkdir($source,0700,true);
    mkdir($web,0700,true);
    $hashes=[];
    foreach ($public as $name=>$contents) {
        file_put_contents($web.'/'.$name,$contents);
        copy($tmp.'/public/'.$name,$source.'/'.$name);
        $hashes[$name]=hash('sha256',$contents);
    }
    file_put_contents($private.'/installed-release.json',json_encode(['version'=>1,'target'=>$target,'public_files'=>$hashes]));
    ksort($hashes);
    if (installedFiles($home,$target)!==$hashes) throw new LogicException('Inventory mismatch');
    mkdir($private.'/releases/'.str_repeat('b',40).'/public',0700,true);
    try {
        installedFiles($home,str_repeat('b',40));
        throw new LogicException('Wrong SHA accepted');
    } catch (RuntimeException $e) { if ($e->getMessage()!=='Unexpected release: version=1 target="'.str_repeat('a',40).'"') throw $e; }
    file_put_contents($web.'/index.php','changed');
    try {
        installedFiles($home,$target);
        throw new LogicException('Public drift accepted');
    } catch (RuntimeException $e) { if ($e->getMessage()!=='File drift') throw $e; }
    file_put_contents($tmp.'/public/registration-client.js','tampered');
    if (releasePlan($tmp,'BOOTSTRAP',$target)===$a) throw new RuntimeException('Tampered package accepted');
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) {
        if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname());
    }
    rmdir($tmp);
}
$preflight = file_get_contents(__DIR__.'/reg-preflight.php');
foreach ([
    '$config[\'registrationEnabled\'] ?? false',
    '$config[\'liveRegistrationUi\'] ?? false',
    '$config[\'legalDocumentsPublished\'] ?? false',
    'REGISTRATION_ENABLED=',
    'LIVE_REGISTRATION_UI_ENABLED=',
    'LEGAL_DOCUMENTS_PUBLISHED='
] as $needle) {
    if (!str_contains($preflight,$needle)) throw new RuntimeException('Missing live-state preflight assertion: '.$needle);
}
if (str_contains($preflight, "Registration must be disabled")) {
    throw new RuntimeException('Preview still rejects enabled registration');
}
echo "RELEASE_PLAN_TEST_OK\n";

