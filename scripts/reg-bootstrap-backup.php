<?php
declare(strict_types=1);
require_once __DIR__.'/reg-bootstrap-preview.php';
require_once __DIR__.'/reg-backup.php';
require_once __DIR__.'/reg-bootstrap-db-backup.php';
// Library only. Caller must hold deployment lock and approved Preview.
function createBootstrapBackup(PDO $pdo,string $home,array $approved,string $target): string {
    if ($home!=='/var/www/u3753675/data' || !preg_match('/^[a-f0-9]{40}$/D',$target)) throw new RuntimeException('Invalid deployment target');
    if (bootstrapPreview($pdo,$home)!==$approved) throw new RuntimeException('Preview baseline changed');
    $parent=$home.'/myvocaldiary-private/backups';
    if (!is_dir($parent) && !mkdir($parent,0700)) throw new RuntimeException('Cannot create backup root');
    if (realpath($parent)!==$parent || is_link($parent) || (fileperms($parent)&0777)!==0700) throw new RuntimeException('Unsafe backup root');
    $dir=$parent.'/bootstrap-'.$target.'-'.bin2hex(random_bytes(12));
    if (!mkdir($dir,0700)) throw new RuntimeException('Cannot create backup directory');
    backupBootstrapFiles($home.'/www/myvocaldiary.ru',$dir.'/public',$approved['public_files']);
    recordEmptyDatabaseBaseline($pdo,$dir);
    if (bootstrapPreview($pdo,$home)!==$approved) throw new RuntimeException('Baseline changed during backup');
    $receipt=json_encode(['version'=>1,'target'=>$target,'baseline'=>$approved,'files_receipt_sha256'=>hash_file('sha256',$dir.'/public.verified.json'),'database_receipt_sha256'=>hash_file('sha256',$dir.'/database-baseline.json')],JSON_THROW_ON_ERROR);
    $tmp=$dir.'/completion.tmp';
    if (file_put_contents($tmp,$receipt,LOCK_EX)!==strlen($receipt) || !chmod($tmp,0600) || !rename($tmp,$dir.'/complete.json')) throw new RuntimeException('Cannot finalize backup');
    return $dir;
}
