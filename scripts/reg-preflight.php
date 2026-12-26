<?php
declare(strict_types=1);
// Read-only REG.RU preflight. Never print configuration or exception details.
try {
    $root = realpath(getcwd());
    $private = realpath($root . '/..');
    if ($private !== realpath(getenv('HOME') . '/myvocaldiary-private') || $private === false) {
        throw new RuntimeException('Unexpected private root');
    }
    if (PHP_VERSION_ID < 80400 || !in_array('argon2id', password_algos(), true)) {
        throw new RuntimeException('PHP requirements');
    }
    foreach (['sodium','pdo_mysql','openssl','json'] as $extension) {
        if (!extension_loaded($extension)) throw new RuntimeException('Missing extension');
    }
    $runtime = $private . '/app-config-runtime.php';
    $path = is_file($runtime) && !is_link($runtime) ? $runtime : $private . '/app-config.php';
    if (is_link($path) || !is_file($path) || (fileperms($path) & 0777) !== 0600) {
        throw new RuntimeException('Unsafe config permissions');
    }
    require $root . '/vendor/autoload.php';
    $config = require $path;
    // Preview is read-only and must accept the live production state.
    // Validate flag types, report their values, but never require registration to be disabled.
    $registrationEnabled = $config['registrationEnabled'] ?? false;
    $liveRegistrationUi = $config['liveRegistrationUi'] ?? false;
    $legalDocumentsPublished = $config['legalDocumentsPublished'] ?? false;
    if (!is_bool($registrationEnabled) || !is_bool($liveRegistrationUi) || !is_bool($legalDocumentsPublished)) {
        throw new RuntimeException('Invalid feature flag types');
    }
    $pdo = \MyVocalDiary\Database::connect($config['database']);
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'u3753675_myvocaldiary') {
        throw new RuntimeException('Unexpected database');
    }
    echo 'PHP_OK=' . PHP_VERSION . PHP_EOL;
    echo 'DATABASE_OK' . PHP_EOL;
    echo 'TABLE_COUNT=' . count($pdo->query('SHOW TABLES')->fetchAll()) . PHP_EOL;
    echo 'REGISTRATION_ENABLED=' . ($registrationEnabled ? 'YES' : 'NO') . PHP_EOL;
    echo 'LIVE_REGISTRATION_UI_ENABLED=' . ($liveRegistrationUi ? 'YES' : 'NO') . PHP_EOL;
    echo 'LEGAL_DOCUMENTS_PUBLISHED=' . ($legalDocumentsPublished ? 'YES' : 'NO') . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, "PREFLIGHT_FAILED\n");
    exit(1);
}
