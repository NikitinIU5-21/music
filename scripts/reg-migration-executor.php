<?php
declare(strict_types=1);
require_once __DIR__.'/reg-migration-plan.php';
require_once __DIR__.'/reg-migration-journal.php';

function executeFixtureMigrations(PDO $pdo, string $root,?int $limit=null): int {
    if (getenv('CI') !== 'true' || getenv('MVD_SYNTHETIC_TEST_ONLY') !== 'yes' ||
        $pdo->query('SELECT DATABASE()')->fetchColumn() !== 'myvocaldiary_test') {
        throw new RuntimeException('Fixture database required');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $lock = 'mvd_fixture_migration_v1';
    $stmt = $pdo->prepare('SELECT GET_LOCK(?, 0)');
    $stmt->execute([$lock]);
    if ((int)$stmt->fetchColumn() !== 1) throw new RuntimeException('Migration lock unavailable');
    try {
        $plan = migrationPlan($root);
        $state = inspectMigrationJournal($pdo, $plan);
        if ($state['bootstrap']) $pdo->exec(migrationJournalDDL());
        $insert = $pdo->prepare("INSERT INTO mvd_deploy_migrations (migration_id,sha256,status) VALUES (?,?,'running')");
        $finish = $pdo->prepare("UPDATE mvd_deploy_migrations SET status=?, finished_at=CURRENT_TIMESTAMP WHERE migration_id=? AND status='running'");
        $count = 0;
        foreach (array_slice($state['pending'],0,$limit) as $entry) {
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
        return $count;
    } finally {
        $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$lock]);
    }
}
