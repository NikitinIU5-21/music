<?php
declare(strict_types=1);
function bootstrapPreview(PDO $pdo, string $home): array {
    $private = $home.'/myvocaldiary-private';
    $public = $home.'/www/myvocaldiary.ru';
    foreach ([$private,$public] as $dir) {
        if (is_link($dir) || realpath($dir) !== $dir || !is_dir($dir)) throw new RuntimeException('Unexpected deployment root');
    }
    if (file_exists($private.'/installed-release.json') || is_link($private.'/installed-release.json')) {
        throw new RuntimeException('Managed release already exists');
    }
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'u3753675_myvocaldiary') throw new RuntimeException('Unexpected database');
    if ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) !== []) throw new RuntimeException('Bootstrap requires empty database');
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($public, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($iterator as $file) {
        if ($file->isLink()) throw new RuntimeException('Unexpected public symlink');
        if ($file->isDir()) continue;
        if (!$file->isFile()) throw new RuntimeException('Unexpected public entry');
        $hash = hash_file('sha256',$file->getPathname());
        if ($hash === false) throw new RuntimeException('Unreadable public file');
        $files[substr($file->getPathname(),strlen($public)+1)] = $hash;
    }
    if (!isset($files['index.html'])) throw new RuntimeException('Existing landing page missing');
    ksort($files,SORT_STRING);
    return ['baseline'=>'BOOTSTRAP','public_files'=>$files,'table_count'=>0,'backup_required'=>true];
}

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
    echo json_encode(bootstrapPreview($pdo,$home),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR,"BOOTSTRAP_PREVIEW_FAILED\n");
    exit(1);
}
