<?php
declare(strict_types=1);
function installedFiles(string $home, string $expected): array {
    $private = $home.'/myvocaldiary-private';
    $public = $home.'/www/myvocaldiary.ru';
    if (!preg_match('/^[a-f0-9]{40}$/D',$expected)) throw new RuntimeException('Invalid SHA');
    $release = $private.'/releases/'.$expected;
    foreach ([$private,$public,$release,$release.'/public'] as $dir) {
        if (realpath($dir)!==$dir || !is_dir($dir)) throw new RuntimeException('Unsafe root');
    }
    $marker = $private.'/installed-release.json';
    if (is_link($marker) || !is_file($marker)) throw new RuntimeException('Missing marker');
    $data = json_decode(file_get_contents($marker),true,32,JSON_THROW_ON_ERROR);
    if (($data['version']??null)!==1 || ($data['target']??null)!==$expected) throw new RuntimeException('Unexpected release: version='.json_encode($data['version']??null,JSON_UNESCAPED_SLASHES).' target='.json_encode($data['target']??null,JSON_UNESCAPED_SLASHES));
    $names = ['index.php','legal.php','register.php','registration-client.js','registration-ui.js','registration.html','telegram-webhook.php'];
    $files = $data['public_files'];
    ksort($files);
    $expanded=array_merge($names,['students.html','calendar.html','student.html','student-ui.js']); sort($expanded);
    if (!in_array(array_keys($files),[$names,$expanded],true) || array_values(array_diff(scandir($public),['.','..']))!==array_keys($files)) throw new RuntimeException('Unexpected inventory');
    foreach ($files as $name=>$hash) {
        $path = $public.'/'.$name;
        $source = $release.'/public/'.$name;
        if (is_link($source) || !is_file($source) || is_link($path) || !is_file($path) || !hash_equals($hash,hash_file('sha256',$path))) throw new RuntimeException('File drift');
    }
    return $files;
}

/** Read-only inventory: the current registration state is not an Apply approval. */
function installedPreviewInventory(PDO $pdo, string $home, string $expected, array $plan, array $config): array {
    // Registration is an explicit boolean; either state is valid for Preview.
    if (!is_bool($config['registrationEnabled']??null)) throw new RuntimeException('Invalid registration flag');
    if ($pdo->query('SELECT DATABASE()')->fetchColumn()!=='u3753675_myvocaldiary') throw new RuntimeException('Unexpected database');
    $files = installedFiles($home,$expected);
    $history = inspectMigrationJournal($pdo,$plan);
    if ($history['bootstrap']) throw new RuntimeException('Installed migration journal required');
    return ['baseline'=>$expected,'public_files'=>$files,'table_count'=>count($pdo->query('SHOW TABLES')->fetchAll()),'pending'=>array_column($history['pending'],'id'),'backup_required'=>true];
}
