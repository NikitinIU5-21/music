<?php
declare(strict_types=1);
function inspectMigrationJournal(PDO $pdo, array $plan): array {
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $name = 'mvd_deploy_migrations';
    if (!in_array($name, $tables, true)) {
        if ($tables !== []) throw new RuntimeException('Unmanaged existing schema; manual reconciliation required');
        return ['bootstrap'=>true, 'pending'=>$plan];
    }
    $rows = $pdo->query('SELECT migration_id, sha256, status FROM mvd_deploy_migrations ORDER BY sequence_no')->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows) > count($plan)) throw new RuntimeException('Unexpected migration history');
    foreach ($rows as $i => $row) {
        if ($row['migration_id'] !== $plan[$i]['id'] || !hash_equals($plan[$i]['sha256'], $row['sha256']) || $row['status'] !== 'applied') {
            throw new RuntimeException('Migration history mismatch or incomplete migration');
        }
    }
    return ['bootstrap'=>false, 'pending'=>array_slice($plan,count($rows))];
}
function migrationJournalDDL(): string {
    return "CREATE TABLE mvd_deploy_migrations (
        sequence_no INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        migration_id VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
        sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        status ENUM('running','applied','failed') NOT NULL,
        started_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        finished_at TIMESTAMP NULL DEFAULT NULL
    ) ENGINE=InnoDB";
}
