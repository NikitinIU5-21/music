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
    if (($data['version']??null)!==1 || ($data['target']??null)!==$expected) throw new RuntimeException('Unexpected release');
    $names = ['index.php','legal.php','register.php','registration-client.js','registration-ui.js','telegram-webhook.php'];
    $files = $data['public_files'];
    ksort($files);
    if (array_keys($files)!==$names || array_values(array_diff(scandir($public),['.','..']))!==$names) throw new RuntimeException('Unexpected inventory');
    foreach ($files as $name=>$hash) {
        $path = $public.'/'.$name;
        $source = $release.'/public/'.$name;
        if (is_link($source) || !is_file($source) || is_link($path) || !is_file($path) || !hash_equals($hash,hash_file('sha256',$path))) throw new RuntimeException('File drift');
    }
    return $files;
}
