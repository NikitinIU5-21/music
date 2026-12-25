<?php
declare(strict_types=1);
// All mutating deployment entrypoints must share this lock.
function withDeploymentLock(PDO $pdo,string $home,callable $operation): mixed {
    if ($home!=='/var/www/u3753675/data') throw new RuntimeException('Unexpected home');
    $private=$home.'/myvocaldiary-private';
    if (realpath($private)!==$private || is_link($private) || (fileperms($private)&0777)!==0700) throw new RuntimeException('Unsafe private root');
    if ($pdo->query('SELECT DATABASE()')->fetchColumn()!=='u3753675_myvocaldiary') throw new RuntimeException('Unexpected database');
    $path=$private.'/deployment.lock';
    if (is_link($path)) throw new RuntimeException('Unsafe lock path');
    $handle=fopen($path,'c');
    if (!$handle) throw new RuntimeException('Cannot open deployment lock');
    $dbLocked=false;
    try {
        if (!chmod($path,0600) || !flock($handle,LOCK_EX|LOCK_NB)) throw new RuntimeException('Deployment already running');
        $dbLocked=(int)$pdo->query("SELECT GET_LOCK('mvd_u3753675_deploy',0)")->fetchColumn()===1;
        if (!$dbLocked) throw new RuntimeException('Database deployment lock unavailable');
        return $operation();
    } finally {
        try {
            if ($dbLocked) $pdo->query("SELECT RELEASE_LOCK('mvd_u3753675_deploy')");
        } finally {
            flock($handle,LOCK_UN);
            fclose($handle);
        }
    }
}
