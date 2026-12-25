<?php
declare(strict_types=1);
require __DIR__.'/reg-backup.php';
$root = sys_get_temp_dir().'/mvd-backup-test-'.bin2hex(random_bytes(12));
mkdir($root,0700);
try {
    mkdir($root.'/public',0700);
    file_put_contents($root.'/public/index.html','fixture');
    $expected=['index.html'=>hash('sha256','fixture')];
    backupBootstrapFiles($root.'/public',$root.'/backup',$expected);
    if (hash_file('sha256',$root.'/backup/index.html')!==$expected['index.html'] || !is_file($root.'/backup.verified.json')) throw new RuntimeException('Backup invalid');
    file_put_contents($root.'/public/index.html','changed');
    $rejected=false;
    try { backupBootstrapFiles($root.'/public',$root.'/changed',$expected); }
    catch (RuntimeException $e) { $rejected=true; }
    if (!$rejected || file_exists($root.'/changed.verified.json')) throw new RuntimeException('Changed source accepted');
    echo "BACKUP_TEST_OK\n";
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) { if ($f->isDir() && !$f->isLink()) rmdir($f->getPathname()); else unlink($f->getPathname()); }
    rmdir($root);
}
