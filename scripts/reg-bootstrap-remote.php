<?php
declare(strict_types=1);
function bootstrapPreview(PDO $pdo, string $home): array {
    $private=$home.'/myvocaldiary-private';
    $public=$home.'/www/myvocaldiary.ru';
    foreach([$private,$public] as $dir){
        if(is_link($dir)||realpath($dir)!==$dir||!is_dir($dir))throw new RuntimeException('Unexpected deployment root');
    }
    $config=$private.'/app-config.php';
    if(is_link($config)||!is_file($config)||(fileperms($config)&0777)!==0600)throw new RuntimeException('Unsafe configuration');
    if(file_exists($private.'/installed-release.json')||is_link($private.'/installed-release.json'))throw new RuntimeException('Managed release already exists');
    if(file_exists($private.'/app-config-runtime.php')||is_link($private.'/app-config-runtime.php'))throw new RuntimeException('Runtime activation config already exists');
    if(is_dir($private.'/releases')||is_link($private.'/releases'))throw new RuntimeException('Unexpected release directory');
    if(is_dir($private.'/backups')||is_link($private.'/backups'))throw new RuntimeException('Unexpected backup directory');
    if($pdo->query('SELECT DATABASE()')->fetchColumn()!=='u3753675_myvocaldiary')throw new RuntimeException('Unexpected database');
    if($pdo->query('SHOW FULL TABLES')->fetchAll()!==[])throw new RuntimeException('Bootstrap requires empty database');
    foreach(['ROUTINES'=>'ROUTINE_SCHEMA','EVENTS'=>'EVENT_SCHEMA','TRIGGERS'=>'TRIGGER_SCHEMA'] as $kind=>$column){
        $stmt=$pdo->prepare("SELECT COUNT(*) FROM information_schema.$kind WHERE $column = ?");
        $stmt->execute(['u3753675_myvocaldiary']);
        if((int)$stmt->fetchColumn()!==0)throw new RuntimeException('Unexpected database objects');
    }
    $entries=array_values(array_diff(scandir($public)?:[],['.','..']));
    if($entries!==[])throw new RuntimeException('Public directory must be empty');
    return ['baseline'=>'BOOTSTRAP','public_files'=>[],'table_count'=>0,'backup_required'=>false];
}

try{
    $home=realpath(getenv('HOME'));
    if($home!=='/var/www/u3753675/data')throw new RuntimeException('Unexpected home');
    $private=$home.'/myvocaldiary-private';
    $path=$private.'/app-config.php';
    if(is_link($path)||!is_file($path)||(fileperms($path)&0777)!==0600)throw new RuntimeException('Unsafe config');
    require $private.'/preview/vendor/autoload.php';
    $config=require $path;
    if(($config['emailDeliveryEnabled']??null)!==false||($config['telegramEnabled']??null)!==false)throw new RuntimeException('Delivery must remain disabled');
    assertApprovedBootstrapLegalDocuments($config);
    $result=withBootstrapPreviewAdmission($home,$private,static function()use($config,$home):array{
        $pdo=\\MyVocalDiary\\Database::connect($config['database']);
        return bootstrapPreview($pdo,$home);
    });
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES).PHP_EOL;
}catch(Throwable $e){
    fwrite(STDERR,"BOOTSTRAP_PREVIEW_FAILED\n");
    exit(1);
}
