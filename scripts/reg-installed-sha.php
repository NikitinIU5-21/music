<?php
declare(strict_types=1);
// Read only the installed revision; never expose configuration or secrets.
try {
    $home = realpath(getenv('HOME'));
    if ($home !== '/var/www/u3753675/data') throw new RuntimeException('Unexpected home');
    $path = $home . '/myvocaldiary-private/installed-release.json';
    if (is_link($path) || !is_file($path) || (fileperms($path) & 0777) !== 0600) throw new RuntimeException('Unsafe marker');
    $marker = json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
    $sha = $marker['target'] ?? null;
    if (($marker['version'] ?? null) !== 1 || !is_string($sha) || !preg_match('/^[a-f0-9]{40}$/D', $sha)) {
        throw new RuntimeException('Invalid marker');
    }
    echo $sha, PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, "INSTALLED_SHA_READ_FAILED\n");
    exit(1);
}
