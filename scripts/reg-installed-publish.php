<?php
declare(strict_types=1);
require_once __DIR__.'/reg-installed-preview.php';
require_once __DIR__.'/reg-bootstrap-publish.php';
require_once __DIR__.'/reg-backup.php';

// File-only rollback snapshot using the existing deployment backup helper.
// Caller holds both deployment locks. No SQL, config writes or bootstrap Apply.
function installedHash(string $path,string $hash): bool {
    clearstatcache(true,$path);
    return !is_link($path) && is_file($path) && hash_file('sha256',$path)===$hash;
}
function installedWrite(string $path,string $raw,int $mode): void {
    $h=fopen($path,'x');
    if (!$h) throw new RuntimeException('Cannot prepare publication file');
    try {
        if (!chmod($path,$mode) || fwrite($h,$raw)!==strlen($raw) || !fflush($h) || !fsync($h)) throw new RuntimeException('Cannot prepare publication file');
    } finally { fclose($h); }
}
function publishInstalled(string $home,string $stage,string $target,string $baseline,array $expected,callable $check,callable $guard): void {
    $private=$home.'/myvocaldiary-private';
    $public=$home.'/www/myvocaldiary.ru';
    $old=$private.'/releases/'.$baseline;
    $marker=$private.'/installed-release.json';
    if ($stage!==$private.'/releases/'.$target || realpath($stage)!==$stage || $target===$baseline) throw new RuntimeException('Invalid staged update');
    if (installedFiles($home,$baseline)!==$expected || (fileperms($marker)&0777)!==0600) throw new RuntimeException('Installed baseline changed');
    $oldBytes=bootstrapPublicFiles($old,$baseline,array_keys($expected));
    $oldHashes=array_map(static fn($v)=>hash('sha256',$v),$oldBytes);
    ksort($oldHashes);
    if ($oldHashes!==$expected) throw new RuntimeException('Installed files do not match previous release');
    $files=bootstrapPublicFiles($stage,$target);
    $hashes=array_map(static fn($v)=>hash('sha256',$v),$files);
    ksort($hashes);
    $markerBytes=file_get_contents($marker);
    if ($markerBytes===false) throw new RuntimeException('Cannot read installed marker');
    $markerHash=hash('sha256',$markerBytes);
    $parent=$private.'/backups';
    if (realpath($parent)!==$parent || is_link($parent) || (fileperms($parent)&0777)!==0700) throw new RuntimeException('Unsafe existing backup root');
    if (stat($parent)['dev']!==stat($public)['dev']) throw new RuntimeException('Publication must be on one filesystem');
    $rollback=$parent.'/update-'.$target.'-'.bin2hex(random_bytes(12));
    if (!mkdir($rollback,0700)) throw new RuntimeException('Cannot prepare rollback directory');
    backupBootstrapFiles($public,$rollback.'/public',$expected);
    installedWrite($rollback.'/previous-marker.json',$markerBytes,0600);
    $receipt=json_encode(['version'=>1,'target'=>$target,'baseline'=>$baseline,'previous_public'=>$expected,'next_public'=>$hashes],JSON_THROW_ON_ERROR);
    installedWrite($rollback.'/publication.json',$receipt,0600);
    if (!mkdir($rollback.'/next',0700) || !mkdir($rollback.'/restore',0700)) throw new RuntimeException('Cannot stage publication');
    foreach ($files as $name=>$raw) {
        installedWrite($rollback.'/next/'.$name,$raw,0644);
        if (isset($oldBytes[$name])) installedWrite($rollback.'/restore/'.$name,$oldBytes[$name],0644);
    }
    $newMarker=json_encode(['version'=>1,'target'=>$target,'backup'=>basename($rollback),'public_files'=>$hashes],JSON_THROW_ON_ERROR);
    installedWrite($rollback.'/next-marker.json',$newMarker,0600);
    $guard();
    if (installedFiles($home,$baseline)!==$expected || !installedHash($marker,$markerHash)) throw new RuntimeException('Baseline changed before publication');
    $switched=[];
    try {
        foreach ($files as $name=>$raw) {
            $dest=$public.'/'.$name;
            if (isset($expected[$name])) {
                if (!installedHash($dest,$expected[$name]) || !rename($rollback.'/next/'.$name,$dest)) throw new RuntimeException('Public switch failed');
            } else {
                if (file_exists($dest) || is_link($dest) || !link($rollback.'/next/'.$name,$dest)) throw new RuntimeException('Public addition failed');
            }
            $switched[]=$name;
        }
        foreach ($hashes as $name=>$hash) if (!installedHash($public.'/'.$name,$hash)) throw new RuntimeException('Published file mismatch');
        if (array_values(array_diff(scandir($public),['.','..']))!==array_keys($hashes)) throw new RuntimeException('Unexpected public inventory');
        $check($stage,$files);
        $guard();
        foreach ($hashes as $name=>$hash) if (!installedHash($public.'/'.$name,$hash)) throw new RuntimeException('Published file drift');
        if (!installedHash($marker,$markerHash) || !rename($rollback.'/next-marker.json',$marker)) throw new RuntimeException('Marker switch failed');
        // Marker commit is the final publication operation. No automatic retry.
    } catch (Throwable $e) {
        $ok=true;
        foreach (array_reverse($switched) as $name) {
            $dest=$public.'/'.$name;
            if (!installedHash($dest,$hashes[$name]) || !(isset($expected[$name]) ? rename($rollback.'/restore/'.$name,$dest) : unlink($dest))) $ok=false;
        }
        try { $ok=$ok && installedFiles($home,$baseline)===$expected && installedHash($marker,$markerHash); }
        catch (Throwable) { $ok=false; }
        throw new RuntimeException($ok?'PUBLICATION_ROLLED_BACK':'PUBLICATION_RECOVERY_REQUIRED',0,$e);
    }
}
