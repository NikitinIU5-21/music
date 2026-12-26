<?php
declare(strict_types=1);
require_once __DIR__.'/reg-migration-plan.php';
function releasePlan(string $root, string $baseline, string $target): array {
    if (!preg_match('/^[a-f0-9]{40}$/D',$target) || ($baseline !== 'BOOTSTRAP' && !preg_match('/^[a-f0-9]{40}$/D',$baseline))) {
        throw new RuntimeException('Invalid release identifiers');
    }
    $files = [];
    foreach (['public','src','database','vendor','scripts'] as $dir) {
        $base = $root.'/'.$dir;
        if (!is_dir($base) || is_link($base)) throw new RuntimeException('Missing release root');
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $file) {
            if (in_array('.git',explode('/',substr($file->getPathname(),strlen($root)+1)),true)) continue;
            if ($file->isLink()) throw new RuntimeException('Symlink in release');
            if ($file->isDir()) continue;
            if (!$file->isFile()) throw new RuntimeException('Unsupported file');
            $name = substr($file->getPathname(),strlen($root)+1);
            $hash = hash_file('sha256',$file->getPathname());
            if ($hash === false) throw new RuntimeException('Unreadable file');
            $files[$name] = $hash;
        }
    }
    $legalRoot=$root.'/docs/legal-published';
    if (!is_dir($legalRoot) || is_link($legalRoot)) throw new RuntimeException('Missing legal publication source');
    foreach (['terms.txt','privacy.txt','personal_data_consent.txt','cookies.txt'] as $name) {
        $path=$legalRoot.'/'.$name;
        if (!is_file($path) || is_link($path)) throw new RuntimeException('Required legal document missing');
        $files['docs/legal-published/'.$name]=hash_file('sha256',$path);
    }
    foreach (['composer.json','composer.lock'] as $name) {
        if (!is_file($root.'/'.$name) || is_link($root.'/'.$name)) throw new RuntimeException('Required release file missing');
        $files[$name] = hash_file('sha256',$root.'/'.$name);
    }
    ksort($files,SORT_STRING);
    return ['version'=>1,'baseline'=>$baseline,'target'=>$target,'files'=>$files,'migrations'=>migrationPlan($root)];
}
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        echo json_encode(releasePlan(dirname(__DIR__),$argv[1]??'', $argv[2]??''),JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
    } catch (Throwable $e) {
        fwrite(STDERR,"RELEASE_PLAN_FAILED\n");
        exit(1);
    }
}
