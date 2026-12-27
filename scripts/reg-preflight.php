<?php
declare(strict_types=1);
// Read-only REG.RU preflight. Report only a safe stage identifier; never print config or exception details.
$stage = 'startup';
try {
    $stage = 'filesystem_roots';
    $root = realpath(getcwd());
    $private = realpath($root . '/..');
    if ($private !== realpath(getenv('HOME') . '/myvocaldiary-private') || $private === false) {
        throw new RuntimeException('Unexpected private root');
    }

    $stage = 'php_runtime';
    if (PHP_VERSION_ID < 80400 || !in_array('argon2id', password_algos(), true)) {
        throw new RuntimeException('PHP requirements');
    }

    $stage = 'php_extensions';
    foreach (['sodium','pdo_mysql','openssl','json'] as $extension) {
        if (!extension_loaded($extension)) throw new RuntimeException('Missing extension');
    }

    $stage = 'config_file_permissions';
    $runtime = $private . '/app-config-runtime.php';
    $path = is_file($runtime) && !is_link($runtime) ? $runtime : $private . '/app-config.php';
    if (is_link($path) || !is_file($path) || (fileperms($path) & 0777) !== 0600) {
        throw new RuntimeException('Unsafe config permissions');
    }

    $stage = 'composer_autoload';
    require $root . '/vendor/autoload.php';

    $stage = 'config_load';
    $config = require $path;

    // Preview is read-only and must accept the live production state.
    // Validate flag types, report their values, but never require registration to be disabled.
    $stage = 'feature_flag_types';
    $registrationEnabled = $config['registrationEnabled'] ?? false;
    $liveRegistrationUi = $config['liveRegistrationUi'] ?? false;
    $legalDocumentsPublished = $config['legalDocumentsPublished'] ?? false;
    if (!is_bool($registrationEnabled) || !is_bool($liveRegistrationUi) || !is_bool($legalDocumentsPublished)) {
        throw new RuntimeException('Invalid feature flag types');
    }

    $inventory = static function() use ($config,&$stage,$registrationEnabled,$liveRegistrationUi,$legalDocumentsPublished): void {
        $stage = 'database_connection';
        $pdo = \\MyVocalDiary\\Database::connect($config['database']);

        $stage = 'database_identity';
        if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'u3753675_myvocaldiary') {
            throw new RuntimeException('Unexpected database');
        }

        $stage = 'database_inventory';
        $tableCount = count($pdo->query('SHOW TABLES')->fetchAll());

        echo 'PHP_OK=' . PHP_VERSION . PHP_EOL;
        echo 'DATABASE_OK' . PHP_EOL;
        echo 'TABLE_COUNT=' . $tableCount . PHP_EOL;
        echo 'REGISTRATION_ENABLED=' . ($registrationEnabled ? 'YES' : 'NO') . PHP_EOL;
        echo 'LIVE_REGISTRATION_UI_ENABLED=' . ($liveRegistrationUi ? 'YES' : 'NO') . PHP_EOL;
        echo 'LEGAL_DOCUMENTS_PUBLISHED=' . ($legalDocumentsPublished ? 'YES' : 'NO') . PHP_EOL;
    };

    $gateRoot = $private . '/maintenance-gate';
    if (!file_exists($gateRoot) && !is_link($gateRoot)) {
        $inventory();
    } else {
        $stage = 'maintenance_admission';
        $gate = new \\SharedPlatform\\MaintenanceBarrier\\FilesystemMaintenanceGate(
            $gateRoot,
            'myvocaldiary',
            static fn(array $request): bool => false
        );
        $gate->withRuntime($inventory);
    }
} catch (Throwable $e) {
    // Emit only a safe exception class and, for PDO failures, a validated SQLSTATE.
    // Never print exception messages, stack traces, DSNs, usernames, passwords or config values.
    $exception = (new ReflectionClass($e))->getShortName();
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/D', $exception)) {
        $exception = 'Throwable';
    }
    $diagnostic = 'PREFLIGHT_FAILED stage=' . $stage . ' exception=' . $exception;
    if ($e instanceof PDOException) {
        $sqlState = null;
        if (is_array($e->errorInfo ?? null) && isset($e->errorInfo[0]) && is_string($e->errorInfo[0])) {
            $sqlState = $e->errorInfo[0];
        } elseif (is_string($e->getCode())) {
            $sqlState = $e->getCode();
        }
        if (is_string($sqlState) && preg_match('/^[A-Z0-9]{5}$/D', $sqlState)) {
            $diagnostic .= ' sqlstate=' . $sqlState;
        }
    }
    fwrite(STDERR, $diagnostic . PHP_EOL);
    exit(1);
}
