<?php
declare(strict_types=1);
require __DIR__.'/reg-installed-apply.php';
function ensure(bool $condition): void { if (!$condition) throw new LogicException('Assertion failed'); }
function refuses(callable $fn,string $message): void {
    try { $fn(); } catch (RuntimeException $e) { ensure($e->getMessage()===$message); return; }
    throw new LogicException('Expected rejection');
}

// Installed code-only Apply must accept either backend-registration state while
// rejecting malformed feature flags. The config hash guard preserves exact bytes.
$validConfig=['applicationId'=>'myvocaldiary','registrationEnabled'=>false,'liveRegistrationUi'=>false,'legalDocumentsPublished'=>true];
validateInstalledApplyConfig($validConfig);
$validConfig['registrationEnabled']=true;
validateInstalledApplyConfig($validConfig);
refuses(fn()=>validateInstalledApplyConfig(['applicationId'=>'myvocaldiary','registrationEnabled'=>'yes','liveRegistrationUi'=>false,'legalDocumentsPublished'=>true]),'Invalid feature flag types');
refuses(fn()=>validateInstalledApplyConfig(['applicationId'=>'other','registrationEnabled'=>true,'liveRegistrationUi'=>false,'legalDocumentsPublished'=>true]),'Invalid application config');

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
        foreach (['registration-client.js','registration-ui.js'] as $name) file_put_contents($release.$sha.'/public/'.$name,$sha);
    }
    $bytes=bootstrapPublicFiles($release.$old,$old);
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
    [$stage,$hashes,$web,$private]=fixture($root.'/rollback',$baseline,$target);
    $marker=file_get_contents($private.'/installed-release.json');
    refuses(fn()=>publishInstalled($root.'/rollback',$stage,$target,$baseline,$hashes,static function(){ throw new RuntimeException('HTTPS fixture failure'); },$noop),'PUBLICATION_ROLLED_BACK');
    ensure(installedFiles($root.'/rollback',$baseline)===$hashes && file_get_contents($private.'/installed-release.json')===$marker);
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
