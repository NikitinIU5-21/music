<?php
declare(strict_types=1);
require __DIR__.'/reg-migration-executor.php';
if (getenv('CI') !== 'true' || getenv('MVD_SYNTHETIC_TEST_ONLY') !== 'yes') exit(1);
$pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=myvocaldiary_test;charset=utf8mb4','mvd_fixture','fixture-only-password',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$root = dirname(__DIR__);
function check(bool $ok): void { if (!$ok) throw new RuntimeException('Assertion failed'); }
function rejected(callable $fn): void {
    try { $fn(); } catch (RuntimeException $e) { return; }
    throw new LogicException('Expected rejection');
}
$plan = migrationPlan($root);
check(count($plan) === 19);
check(executeFixtureMigrations($pdo,$root) === count($plan));
check(executeFixtureMigrations($pdo,$root) === 0);
$pdo->exec("UPDATE mvd_deploy_migrations SET status='failed' WHERE sequence_no=1");
rejected(fn()=>executeFixtureMigrations($pdo,$root));
$pdo->exec("UPDATE mvd_deploy_migrations SET status='applied', sha256=REPEAT('0',64) WHERE sequence_no=1");
rejected(fn()=>executeFixtureMigrations($pdo,$root));
echo "MIGRATION_TEST_OK\n";

