<?php
declare(strict_types=1);
require_once __DIR__.'/reg-migration-plan.php';
require_once __DIR__.'/reg-migration-journal.php';

function fixtureMigrationDigest(array $plan): string {
    return hash('sha256',json_encode(['database'=>'myvocaldiary_test','purpose'=>'ddl','plan'=>$plan],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
}

function executeFixtureMigrations(PDO $pdo, string $root, \SharedPlatform\MaintenanceBarrier\FilesystemMaintenanceGate $gate, string $operationId, string $approvalDigest, array $approvedPlan): int {
    if (PHP_SAPI !== 'cli' || getenv('CI') !== 'true' || getenv('MVD_SYNTHETIC_TEST_ONLY') !== 'yes') {
        throw new RuntimeException('Fixture database required');
    }
    if (!hash_equals(fixtureMigrationDigest($approvedPlan),$approvalDigest) || migrationPlan($root)!==$approvedPlan)
        throw new RuntimeException('Fixture approval mismatch');
    return $gate->withMaintenance($operationId,'ddl',$approvalDigest,static function()use($pdo,$root,$approvedPlan):int {
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'myvocaldiary_test') {
        throw new RuntimeException('Fixture database required');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $lock = 'mvd_fixture_migration_v1';
    $stmt = $pdo->prepare('SELECT GET_LOCK(?, 0)');
    $stmt->execute([$lock]);
    if ((int)$stmt->fetchColumn() !== 1) throw new RuntimeException('Migration lock unavailable');
    try {
        $plan = migrationPlan($root);
        if ($plan!==$approvedPlan) throw new RuntimeException('Approved fixture plan changed');
        $state = inspectMigrationJournal($pdo, $plan);
        if ($state['bootstrap']) $pdo->exec(migrationJournalDDL());
        $insert = $pdo->prepare("INSERT INTO mvd_deploy_migrations (migration_id,sha256,status) VALUES (?,?,'running')");
        $finish = $pdo->prepare("UPDATE mvd_deploy_migrations SET status=?, finished_at=CURRENT_TIMESTAMP WHERE migration_id=? AND status='running'");
        $count = 0;
        foreach ($state['pending'] as $entry) {
            $sql = file_get_contents($root.'/'.$entry['path']);
            if ($sql === false || !hash_equals($entry['sha256'], hash('sha256',$sql))) throw new RuntimeException('Migration changed');
            $insert->execute([$entry['id'],$entry['sha256']]);
            try {
                $pdo->exec($sql);
                $finish->execute(['applied',$entry['id']]);
                if ($finish->rowCount() !== 1) throw new RuntimeException('Journal update failed');
                $count++;
            } catch (Throwable $e) {
                $finish->execute(['failed',$entry['id']]);
                throw new RuntimeException('Fixture migration failed: '.$entry['id']);
            }
        }
        if (inspectMigrationJournal($pdo,$plan)['pending']!==[]) throw new RuntimeException('Incomplete migrations');
        return $count;
    } finally {
        $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$lock]);
    }
    });
}
