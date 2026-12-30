<?php
declare(strict_types=1);
require __DIR__.'/reg-installed-apply.php';
function ensure(bool $condition): void { if (!$condition) throw new LogicException('Assertion failed'); }
function refuses(callable $fn,string $message): void {
    try { $fn(); } catch (RuntimeException $e) { ensure($e->getMessage()===$message); return; }
    throw new LogicException('Expected rejection');
}

$base=['applicationId'=>'myvocaldiary','registrationEnabled'=>true,'legalDocumentsPublished'=>true];
// Existing installations may predate the optional live UI gate. Missing means
// false in the renderer; Apply must preserve the exact config bytes.
validateInstalledApplyConfig($base);
$withUi=$base+['liveRegistrationUi'=>false];
validateInstalledApplyConfig($withUi);
$withUi['liveRegistrationUi']=true;
validateInstalledApplyConfig($withUi);
$disabled=$base;
$disabled['registrationEnabled']=false;
validateInstalledApplyConfig($disabled);
refuses(fn()=>validateInstalledApplyConfig($base+['liveRegistrationUi'=>'yes']),'Invalid optional live UI flag type');
refuses(fn()=>validateInstalledApplyConfig(['applicationId'=>'myvocaldiary','registrationEnabled'=>'yes','legalDocumentsPublished'=>true]),'Invalid required feature flag types');
refuses(fn()=>validateInstalledApplyConfig(['applicationId'=>'other','registrationEnabled'=>true,'legalDocumentsPublished'=>true]),'Invalid application config');

$old=[['id'=>'mvd/003_teacher_lessons','path'=>'database/mysql/003_teacher_lessons.sql','sha256'=>str_repeat('a',64)]];
$entry=['id'=>STUDENT_MIGRATION_ID,'path'=>STUDENT_MIGRATION_PATH,'sha256'=>str_repeat('b',64)];
$new=[...$old,$entry];
ensure(installedMigrationDelta($old,$old,[],false)===[]);
ensure(installedMigrationDelta($old,$new,[STUDENT_MIGRATION_ID],true)===[$entry]);
refuses(fn()=>installedMigrationDelta($old,$new,[STUDENT_MIGRATION_ID],false),'Unexpected installed migration plan');
refuses(fn()=>installedMigrationDelta($old,$new,[],true),'Unexpected installed migration plan');
refuses(fn()=>installedMigrationDelta($old,[...$new,$entry],[STUDENT_MIGRATION_ID],true),'Unexpected installed migration plan');
$changed=$new; $changed[0]['sha256']=str_repeat('c',64);
refuses(fn()=>installedMigrationDelta($old,$changed,[STUDENT_MIGRATION_ID],true),'Unexpected installed migration plan');
$changed=$new; $changed[1]['path']='database/mysql/other.sql';
refuses(fn()=>installedMigrationDelta($old,$changed,[STUDENT_MIGRATION_ID],true),'Unexpected installed migration plan');
refuses(fn()=>studentDumpOptions(['dsn'=>'mysql:dbname=other','user'=>'x','password'=>'y'],'myvocaldiary_test'),'Unexpected dump database');
ensure(str_contains(studentDumpOptions(['dsn'=>'mysql:host=127.0.0.1;dbname=myvocaldiary_test','user'=>'x','password'=>'secret'],'myvocaldiary_test'),'host="127.0.0.1"'));

$root=sys_get_temp_dir().'/mvd-installed-fixture-'.bin2hex(random_bytes(12));
mkdir($root,0700);
$baseline=str_repeat('a',40);
$target=str_repeat('b',40);
function fixture(string $home,string $old,string $new): array {
    $private=$home.'/myvocaldiary-private';
    $web=$home.'/www/myvocaldiary.ru';
    $release=$private.'/releases/';
    mkdir($web,0700,true);
    mkdir($private.'/backups',0700,true);
    foreach ([$old,$new] as $sha) {
        mkdir($release.$sha.'/public',0700,true);
        foreach (array_keys(publicEntrypoints($sha)) as $name) file_put_contents($release.$sha.'/public/'.$name,'fixture');
        foreach (['registration-client.js','registration-ui.js','registration.html',...($sha===$new ? ['students.html','calendar.html','student.html','student-ui.js'] : [])] as $name) file_put_contents($release.$sha.'/public/'.$name,$sha);
    }
    $bytes=bootstrapPublicFiles($release.$old,$old,['index.php','legal.php','register.php','registration-client.js','registration-ui.js','registration.html','telegram-webhook.php']);
    foreach ($bytes as $name=>$raw) file_put_contents($web.'/'.$name,$raw);
    $hashes=array_map(static fn($v)=>hash('sha256',$v),$bytes);
    ksort($hashes);
    installedWrite($private.'/installed-release.json',json_encode(['version'=>1,'target'=>$old,'public_files'=>$hashes],JSON_THROW_ON_ERROR),0600);
    return [$release.$new,$hashes,$web,$private];
}
$noop=static function(): void {};
try {
    [$stage,$hashes,$web,$private]=fixture($root.'/success',$baseline,$target);
    publishInstalled($root.'/success',$stage,$target,$baseline,$hashes,$noop,$noop);
    $new=installedFiles($root.'/success',$target);
    ensure($new!==$hashes && is_dir($private.'/releases/'.$baseline));
    ensure(isset($new['student.html'],$new['student-ui.js'],$new['calendar.html'],$new['students.html']));
    [$stage,$hashes,$web,$private]=fixture($root.'/rollback',$baseline,$target);
    $marker=file_get_contents($private.'/installed-release.json');
    refuses(fn()=>publishInstalled($root.'/rollback',$stage,$target,$baseline,$hashes,static function(){ throw new RuntimeException('HTTPS fixture failure'); },$noop),'PUBLICATION_ROLLED_BACK');
    ensure(installedFiles($root.'/rollback',$baseline)===$hashes && file_get_contents($private.'/installed-release.json')===$marker);
    ensure(!file_exists($web.'/student.html') && !file_exists($web.'/students.html') && !file_exists($web.'/student-ui.js') && !file_exists($web.'/calendar.html'));
    [$stage,$hashes,$web,$private]=fixture($root.'/drift',$baseline,$target);
    file_put_contents($web.'/index.php','drift');
    refuses(fn()=>publishInstalled($root.'/drift',$stage,$target,$baseline,$hashes,$noop,$noop),'File drift');
    ensure(file_get_contents($web.'/index.php')==='drift');
    [$stage,$hashes,$web,$private]=fixture($root.'/guard',$baseline,$target);
    $calls=0;
    $guard=static function() use (&$calls): void { if (++$calls===2) throw new RuntimeException('configuration drift'); };
    refuses(fn()=>publishInstalled($root.'/guard',$stage,$target,$baseline,$hashes,$noop,$guard),'PUBLICATION_ROLLED_BACK');
    ensure(installedFiles($root.'/guard',$baseline)===$hashes);
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); }
    rmdir($root);
}
echo "INSTALLED_APPLY_TEST_OK\n";
