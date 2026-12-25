<?php
declare(strict_types=1);
require_once __DIR__.'/reg-release-plan.php';
// Library only; caller holds deployment locks.
function stageVerifiedRelease(string $source,string $home,array $approved,string $baseline='BOOTSTRAP'): string {
    if ($home!=='/var/www/u3753675/data' || ($approved['baseline']??null)!==$baseline) throw new RuntimeException('Unexpected deployment root');
    $target=$approved['target']??'';
    if (releasePlan($source,$baseline,$target)!==$approved) throw new RuntimeException('Source manifest mismatch');
    $private=$home.'/myvocaldiary-private';
    if (realpath($private)!==$private || (fileperms($private)&0777)!==0700) throw new RuntimeException('Unsafe private root');
    $parent=$private.'/releases';
    if (!is_dir($parent) && !mkdir($parent,0700)) throw new RuntimeException('Cannot create releases root');
    if (realpath($parent)!==$parent || is_link($parent) || (fileperms($parent)&0777)!==0700) throw new RuntimeException('Unsafe releases root');
    $dest=$parent.'/'.$target;
    if (file_exists($dest) || is_link($dest) || !mkdir($dest,0700)) throw new RuntimeException('Release already exists');
    foreach ($approved['files'] as $name=>$hash) {
        if (str_starts_with($name,'/') || preg_match('~(^|/)\.{1,2}(/|$)~',$name)) throw new RuntimeException('Unsafe release path');
        $src=$source.'/'.$name;
        $dst=$dest.'/'.$name;
        if (realpath($src)!==$src || !is_file($src) || hash_file('sha256',$src)!==$hash) throw new RuntimeException('Source changed');
        if (!is_dir(dirname($dst)) && !mkdir(dirname($dst),0700,true)) throw new RuntimeException('Cannot create release directory');
        if (!copy($src,$dst) || !chmod($dst,0600) || hash_file('sha256',$dst)!==$hash) throw new RuntimeException('Release copy failed');
    }
    if (releasePlan($dest,$baseline,$target)!==$approved) throw new RuntimeException('Staged manifest mismatch');
    return $dest;
}
