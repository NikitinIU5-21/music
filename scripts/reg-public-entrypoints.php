<?php
declare(strict_types=1);
// Pure generator; does not write or activate public files.
function publicEntrypoints(string $target): array {
    if (!preg_match('/^[a-f0-9]{40}$/D',$target)) throw new RuntimeException('Invalid release SHA');
    $private='/var/www/u3753675/data/myvocaldiary-private';
    $files=[];
    foreach (['index.php','register.php','legal.php','telegram-webhook.php'] as $name) {
        $config=var_export('MVD_PRIVATE_CONFIG='.$private.'/app-config-runtime.php',true);
        $entry=var_export($private.'/releases/'.$target.'/public/'.$name,true);
        $files[$name]="<?php\ndeclare(strict_types=1);\nif (!putenv(".$config.") || !is_file(".$entry.")) { http_response_code(503); exit; }\nrequire ".$entry.";\n";
    }
    return $files;
}
