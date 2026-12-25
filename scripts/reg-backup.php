<?php
declare(strict_types=1);
// Library only: no deployment entrypoint.
function backupBootstrapFiles(string $public, string $backup, array $expected): void {
    if (realpath($public)!==$public || is_link($public) || !$expected) throw new RuntimeException('Invalid source');
    if (file_exists($backup) || is_link($backup)) throw new RuntimeException('Backup already exists');
    $parent = dirname($backup);
    if (realpath($parent)!==$parent || is_link($parent) || str_starts_with($parent.'/', $public.'/')) throw new RuntimeException('Invalid backup parent');
    if (!mkdir($backup,0700)) throw new RuntimeException('Cannot create backup');
    foreach ($expected as $name=>$hash) {
        if (!is_string($name) || !preg_match('~^[a-zA-Z0-9._/-]+$~D',$name) || preg_match('~(^|/)\.{1,2}(/|$)~',$name) || str_starts_with($name,'/') || !preg_match('/^[a-f0-9]{64}$/D',$hash)) throw new RuntimeException('Invalid inventory');
        $src = $public.'/'.$name;
        $dst = $backup.'/'.$name;
        if (realpath($src)!==$src || is_link($src) || !is_file($src) || hash_file('sha256',$src)!==$hash) throw new RuntimeException('Source changed');
        if (!is_dir(dirname($dst)) && !mkdir(dirname($dst),0700,true)) throw new RuntimeException('Cannot create directory');
        if (!copy($src,$dst) || !chmod($dst,0600) || hash_file('sha256',$dst)!==$hash || hash_file('sha256',$src)!==$hash) throw new RuntimeException('Backup verification failed');
    }
    $manifest = json_encode($expected,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
    $marker = $backup.'.verified.json';
    $handle = fopen($marker,'x');
    if (!$handle) throw new RuntimeException('Cannot create verification marker');
    try {
        if (!chmod($marker,0600) || fwrite($handle,$manifest)!==strlen($manifest) || !fflush($handle)) throw new RuntimeException('Cannot record verification');
    } finally { fclose($handle); }
}
