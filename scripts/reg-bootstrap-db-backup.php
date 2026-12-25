<?php
declare(strict_types=1);
// Empty-schema baseline only; not a backup of an existing database.
function recordEmptyDatabaseBaseline(PDO $pdo,string $directory): void {
    if (realpath($directory)!==$directory || is_link($directory) || (fileperms($directory)&0777)!==0700) throw new RuntimeException('Unsafe backup directory');
    $database=$pdo->query('SELECT DATABASE()')->fetchColumn();
    if ($database!=='u3753675_myvocaldiary') throw new RuntimeException('Unexpected database');
    if ($pdo->query('SHOW FULL TABLES')->fetchAll()!==[]) throw new RuntimeException('Database is not empty');
    foreach (['ROUTINES','EVENTS','TRIGGERS'] as $kind) {
        $column=['ROUTINES'=>'ROUTINE_SCHEMA','EVENTS'=>'EVENT_SCHEMA','TRIGGERS'=>'TRIGGER_SCHEMA'][$kind];
        $stmt=$pdo->prepare("SELECT COUNT(*) FROM information_schema.$kind WHERE $column = ?");
        $stmt->execute([$database]);
        if ((int)$stmt->fetchColumn()!==0) throw new RuntimeException('Unexpected database objects');
    }
    $data=json_encode(['version'=>1,'database'=>$database,'kind'=>'empty-schema-baseline','recorded_at'=>gmdate(DATE_ATOM)],JSON_THROW_ON_ERROR);
    $path=$directory.'/database-baseline.json';
    $handle=fopen($path,'x');
    if (!$handle) throw new RuntimeException('Cannot record baseline');
    try {
        if (!chmod($path,0600) || fwrite($handle,$data)!==strlen($data) || !fflush($handle)) throw new RuntimeException('Baseline write failed');
    } finally { fclose($handle); }
}
