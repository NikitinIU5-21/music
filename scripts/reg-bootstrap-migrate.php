<?php
declare(strict_types=1);
require_once __DIR__.'/reg-migration-plan.php';
require_once __DIR__.'/reg-migration-journal.php';
// No CLI entrypoint. Only an approved Apply orchestrator may call this.
function migrateBootstrap(PDO $pdo,string $stage,array $approvedPlan,string $backupDir): int {
    if ($pdo->query('SELECT DATABASE()')->fetchColumn()!=='u3753675_myvocaldiary') throw new RuntimeException('Unexpected database');
    if ((int)$pdo->query("SELECT IS_USED_LOCK('mvd_u3753675_deploy') = CONNECTION_ID()")->fetchColumn()!==1) throw new RuntimeException('Deployment lock required');
    if (!is_file($backupDir.'/complete.json') || is_link($backupDir.'/complete.json')) throw new RuntimeException('Completed backup required');
    $plan=migrationPlan($stage);
    if ($plan!==$approvedPlan) throw new RuntimeException('Migration plan changed');
    $state=inspectMigrationJournal($pdo,$plan);
    if (!$state['bootstrap'] || $state['pending']!==$plan) throw new RuntimeException('Empty bootstrap required');
    $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $pdo->exec(migrationJournalDDL());
    $insert=$pdo->prepare("INSERT INTO mvd_deploy_migrations (migration_id,sha256,status) VALUES (?,?,'running')");
    $finish=$pdo->prepare("UPDATE mvd_deploy_migrations SET status=?, finished_at=CURRENT_TIMESTAMP WHERE migration_id=? AND status='running'");
    foreach ($plan as $entry) {
        $sql=file_get_contents($stage.'/'.$entry['path']);
        if ($sql===false || !hash_equals($entry['sha256'],hash('sha256',$sql))) throw new RuntimeException('Migration changed');
        $insert->execute([$entry['id'],$entry['sha256']]);
        try {
            $pdo->exec($sql);
            $finish->execute(['applied',$entry['id']]);
            if ($finish->rowCount()!==1) throw new RuntimeException('Journal update failed');
        } catch (Throwable $e) {
            $finish->execute(['failed',$entry['id']]);
            throw new RuntimeException('Bootstrap migration failed: '.$entry['id']);
        }
    }
    if (inspectMigrationJournal($pdo,$plan)['pending']!==[]) throw new RuntimeException('Incomplete migrations');
    return count($plan);
}
