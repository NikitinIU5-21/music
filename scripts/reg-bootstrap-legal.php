<?php
declare(strict_types=1);

// The repository is the single source of truth for the four published legal documents.
// No runtime document constructor, template substitution or separate private source files.
const MVD_BOOTSTRAP_LEGAL_VERSION='v1_0';
const MVD_BOOTSTRAP_LEGAL_HASHES=[
    'terms'=>'624da7f32989dcaa43867018980c7da72e20eae5a6f92a2226df76e03a0b8af7',
    'privacy'=>'2b2a00cb699efffc970b7d7d95a746b1254109cd5104b3904c634f38d7727c81',
    'personal_data_consent'=>'aa3e7eb79538225e53017292cc6e8ad699b439848de0aba890a77dea79ca471f',
    'cookies'=>'fd4a0062208d61760bd2b87b877df9c120b3cd2ede33187bca743a9e43cc8b5a',
];

function approvedBootstrapLegalFiles(array $config): array {
    $source=realpath(dirname(__DIR__).'/docs/legal-published');
    if($source===false||is_link(dirname(__DIR__).'/docs/legal-published')||!is_dir($source))throw new RuntimeException('Repository legal documents unavailable');
    $private='/var/www/u3753675/data/myvocaldiary-private';
    $root=$config['legalDocumentDirectory']??'';
    if(!is_string($root)||$root!==$private.'/legal'||is_link($root))throw new RuntimeException('Unexpected legal publication directory');
    $files=[];
    foreach(MVD_BOOTSTRAP_LEGAL_HASHES as $type=>$expected){
        $path=$source.'/'.$type.'.txt';
        $real=realpath($path);
        if($real===false||is_link($path)||!str_starts_with($real,$source.'/')||!is_file($real))throw new RuntimeException('Repository legal document missing: '.$type);
        $actual=hash_file('sha256',$real);
        if(!is_string($actual)||!hash_equals($expected,$actual))throw new RuntimeException('Repository legal document digest mismatch: '.$type);
        $bytes=file_get_contents($real);
        if(!is_string($bytes)||$bytes===''||!preg_match('//u',$bytes)||str_contains($bytes,'НЕ ДЛЯ ПУБЛИКАЦИИ')||str_contains($bytes,'{{'))throw new RuntimeException('Invalid final legal document: '.$type);
        $files[$type]=['path'=>$real,'sha256'=>$actual,'bytes'=>$bytes];
    }
    return $files;
}

function assertApprovedBootstrapLegalDocuments(array $config): void {
    approvedBootstrapLegalFiles($config);
}

function publishBootstrapLegalDocuments(PDO $pdo,array $config): void {
    $files=approvedBootstrapLegalFiles($config);
    $root=$config['legalDocumentDirectory'];
    if(!is_dir($root)&&!mkdir($root,0700,true))throw new RuntimeException('Cannot create private legal directory');
    if(is_link($root)||realpath($root)!==$root)throw new RuntimeException('Unsafe private legal directory');
    foreach($files as $type=>$file){
        $dir=$root.'/'.$type;
        if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('Cannot create legal document directory: '.$type);
        if(is_link($dir)||realpath($dir)!==$dir)throw new RuntimeException('Unsafe legal document directory: '.$type);
        $target=$dir.'/'.MVD_BOOTSTRAP_LEGAL_VERSION.'.txt';
        if(file_exists($target)||is_link($target))throw new RuntimeException('Legal document destination already exists: '.$type);
        $tmp=$target.'.tmp';
        if(file_exists($tmp)||is_link($tmp))throw new RuntimeException('Legal document temporary file already exists: '.$type);
        if(!copy($file['path'],$tmp)||!chmod($tmp,0600)||hash_file('sha256',$tmp)!==$file['sha256']||!rename($tmp,$target)){
            if(is_file($tmp)&&!is_link($tmp))unlink($tmp);
            throw new RuntimeException('Cannot publish legal document: '.$type);
        }
    }
    $registry=new \\SharedPlatform\\Consent\\DocumentRegistry($pdo,'myvocaldiary');
    $required=['terms'=>true,'privacy'=>false,'personal_data_consent'=>true,'cookies'=>false];
    foreach($files as $type=>$file)$registry->publish($type,MVD_BOOTSTRAP_LEGAL_VERSION,$file['sha256'],$required[$type]);
    $current=$registry->current();
    $byType=[];
    foreach($current as $document)$byType[$document['document_type']]=$document;
    foreach(MVD_BOOTSTRAP_LEGAL_HASHES as $type=>$expected){
        $document=$byType[$type]??null;
        if(!is_array($document)||($document['document_version']??null)!==MVD_BOOTSTRAP_LEGAL_VERSION||!hash_equals($expected,(string)($document['document_digest']??'')))throw new RuntimeException('Legal registry verification failed: '.$type);
    }
}
