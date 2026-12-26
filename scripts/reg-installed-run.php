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
    $known = [
        'Unexpected home',
        'Unsafe configuration',
        'Invalid SHA',
        'Unsafe root',
        'Missing marker',
        'Unexpected release',
        'Unexpected inventory',
        'File drift',
        'Invalid registration flag',
        'Unexpected database',
        'Installed migration journal required',
        'Unmanaged existing schema; manual reconciliation required',
        'Unexpected migration history',
        'Migration history mismatch or incomplete migration',
        'Unexpected platform revision',
        'Unsupported manifest',
        'Invalid migration ID',
        'Invalid migration path',
        'Missing migration',
        'Unreadable migration',
    ];
    $reason = in_array($e->getMessage(), $known, true)
        ? $e->getMessage()
        : 'Unexpected exception: '.get_class($e);
    fwrite(STDERR, "INSTALLED_PREVIEW_FAILED: ".$reason.PHP_EOL);
    exit(1);
}
