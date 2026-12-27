<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../vendor/autoload.php';
if($argc!==3||$argv[2]!=='--approved'){fwrite(STDERR,"Usage: php publish-legal-documents.php VERSION --approved\n");exit(1);}
$version=$argv[1];
if(!preg_match('/\A[a-zA-Z0-9._-]{1,64}\z/D',$version))exit(1);
$path=getenv('MVD_PRIVATE_CONFIG');
if(!$path||!is_file($path))exit(1);
$config=require $path;
if(($config['applicationId']??null)!=='myvocaldiary')exit(1);
$root=realpath($config['legalDocumentDirectory']??'');
if(!$root||!is_dir($root))exit(1);
$documents=['terms'=>true,'personal_data_consent'=>true,'privacy'=>false,'cookies'=>false];
$digests=[];
foreach($documents as $type=>$required){
    $file=realpath($root.'/'.$type.'/'.$version.'.txt');
    if(!$file||!str_starts_with($file,$root.DIRECTORY_SEPARATOR)||!is_file($file)||filesize($file)>1048576)throw new RuntimeException('Missing approved document: '.$type);
    $bytes=file_get_contents($file);
    if($bytes===false||trim($bytes)===''||!preg_match('//u',$bytes)||str_contains($bytes,'{{')||str_contains($bytes,'НЕ ДЛЯ ПУБЛИКАЦИИ'))throw new RuntimeException('Unapproved document: '.$type);
    $digests[$type]=hash('sha256',$bytes);
}
try {
    \MyVocalDiary\RuntimeAdmission::withRuntime($config, static function() use ($config,$documents,$version,$digests): void {
$pdo=\MyVocalDiary\Database::connect($config['database']);
$registry=new \SharedPlatform\Consent\DocumentRegistry($pdo,$config['applicationId']);
foreach($documents as $type=>$required){
    $registry->publish($type,$version,$digests[$type],$required);
    echo $type.' '.$version.' '.$digests[$type].PHP_EOL;
}
echo "Registry updated. Registration flags unchanged.\n";
    });
} catch (Throwable $e) {
    fwrite(STDERR,"Runtime operation unavailable\n"); exit(1);
}
