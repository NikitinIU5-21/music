<?php
declare(strict_types=1);
function migrationPlan(string $root): array {
    $manifest = json_decode(file_get_contents($root.'/scripts/reg-migrations.json'), true, 512, JSON_THROW_ON_ERROR);
    if ($manifest['version'] !== 1) throw new RuntimeException('Unsupported manifest');
    $installed = json_decode(file_get_contents($root.'/vendor/composer/installed.json'), true, 512, JSON_THROW_ON_ERROR);
    $matches = array_values(array_filter($installed['packages'], static fn($p) => $p['name'] === 'nikitiniu5-21/shared-platform'));
    if (count($matches) !== 1 || ($matches[0]['source']['reference'] ?? $matches[0]['dist']['reference'] ?? '') !== $manifest['sharedPlatformCommit']) {
        throw new RuntimeException('Unexpected platform revision');
    }
    $plan = [];
    foreach ($manifest['migrations'] as $entry) {
        $id = $entry['id'];
        $path = $entry['path'];
        if (!preg_match('~^(platform|mvd)/[a-z0-9_]+$~D', $id) || isset($plan[$id])) throw new RuntimeException('Invalid migration ID');
        if (!preg_match('~^(vendor/nikitiniu5-21/shared-platform/)?database/mysql/[a-z0-9_]+[.]sql$~D', $path)) throw new RuntimeException('Invalid migration path');
        $file = realpath($root.'/'.$path);
        if ($file === false || !str_starts_with($file, $root.'/') || !is_file($file)) throw new RuntimeException('Missing migration');
        $hash = hash_file('sha256', $file);
        if ($hash === false || filesize($file) === 0) throw new RuntimeException('Unreadable migration');
        $plan[$id] = ['id'=>$id, 'path'=>$path, 'sha256'=>$hash];
    }
    return array_values($plan);
}
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        echo json_encode(migrationPlan(dirname(__DIR__)), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
    } catch (Throwable $e) {
        fwrite(STDERR, "MIGRATION_PLAN_FAILED\n");
        exit(1);
    }
}
