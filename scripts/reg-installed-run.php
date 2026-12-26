<?php
try {
    $home = realpath(getenv('HOME'));
    if ($home !== '/var/www/u3753675/data') throw new RuntimeException('Unexpected home');
    $private = $home.'/myvocaldiary-private';
    $path = $private.'/app-config.php';
    if (is_link($path) || !is_file($path) || (fileperms($path)&0777)!==0600) throw new RuntimeException('Unsafe configuration');
    require $private.'/preview/vendor/autoload.php';
    $config = require $path;
    $pdo = \MyVocalDiary\Database::connect($config['database']);
    echo json_encode(installedPreviewInventory($pdo,$home,EXPECTED_SHA,REVIEWED_PLAN,$config),JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR,"INSTALLED_PREVIEW_FAILED\n");
    exit(1);
}
