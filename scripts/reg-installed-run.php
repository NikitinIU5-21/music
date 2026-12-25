<?php
try {
    $home = realpath(getenv('HOME'));
    if ($home !== '/var/www/u3753675/data') throw new RuntimeException('Unexpected home');
    $private = $home.'/myvocaldiary-private';
    $path = $private.'/app-config.php';
    if (is_link($path) || !is_file($path) || (fileperms($path)&0777)!==0600) throw new RuntimeException('Unsafe configuration');
    require $private.'/preview/vendor/autoload.php';
    $config = require $path;
    if (($config['registrationEnabled']??null)!==false) throw new RuntimeException('Registration must be disabled');
    $pdo = \MyVocalDiary\Database::connect($config['database']);
    if ($pdo->query('SELECT DATABASE()')->fetchColumn()!=='u3753675_myvocaldiary') throw new RuntimeException();
    $files = installedFiles($home,EXPECTED_SHA);
    $history = inspectMigrationJournal($pdo,REVIEWED_PLAN);
    if ($history['bootstrap']) throw new RuntimeException();
    echo json_encode(['baseline'=>EXPECTED_SHA,'public_files'=>$files,'table_count'=>count($pdo->query('SHOW TABLES')->fetchAll()),'pending'=>array_column($history['pending'],'id'),'backup_required'=>true],JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR,"INSTALLED_PREVIEW_FAILED\n");
    exit(1);
}
