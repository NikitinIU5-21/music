<?php
try {
    $home = realpath(getenv('HOME'));
    if ($home !== '/var/www/u3753675/data') throw new RuntimeException('Unexpected home');
    $private = $home.'/myvocaldiary-private';
    $path = $private.'/app-config-runtime.php';
    if (is_link($path) || !is_file($path) || (fileperms($path)&0777)!==0600) throw new RuntimeException('Unsafe runtime configuration');
    require $private.'/preview/vendor/autoload.php';
    $config = require $path;
    \\MyVocalDiary\\RuntimeAdmission::withRuntime($config,static function()use($home,$config):void{
        $pdo = \\MyVocalDiary\\Database::connect($config['database']);
        echo json_encode(installedPreviewInventory($pdo,$home,EXPECTED_SHA,REVIEWED_PLAN,$config),JSON_THROW_ON_ERROR).PHP_EOL;
    });
    } catch (Throwable $e) {
    $known = [
        'Unexpected home',
        'Unsafe configuration',
        'Unsafe runtime configuration',
        'Maintenance admission unavailable',
        'Unsafe maintenance root',
        'Maintenance gate closed',
        'Maintenance gate busy',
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
    $message = $e->getMessage();
    $safeReleaseMarker = preg_match('/^Unexpected release: version=(null|[0-9]+) target=(null|[a-f0-9]{40})$/D', $message) === 1;
    $reason = in_array($message, $known, true) || $safeReleaseMarker
        ? $message
        : 'Unexpected exception: '.get_class($e);
    fwrite(STDERR, "INSTALLED_PREVIEW_FAILED: ".$reason.PHP_EOL);
    exit(1);
}
