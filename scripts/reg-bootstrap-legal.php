<?php
declare(strict_types=1);

const MVD_BOOTSTRAP_LEGAL_VERSION='v1_0';
const MVD_BOOTSTRAP_LEGAL_HASHES=[
    'terms'=>'f9ba0fd466de72645f1b5fba60ec860d7f77ec4110fcfc1177d8ba6151cae263',
    'privacy'=>'b0df5d61926010db01e5611d59f4056282c8653c1f923652aded6f8c410be0a7',
    'personal_data_consent'=>'dab293b265ea0a85bd2ecee85352462f0ddac23bc0f9a72729a06c92c583e28e',
    'cookies'=>'919e10164d4bd97d1cb0376476b68ff79e89bd414caacc14592243df5ea1c49e',
];

function approvedBootstrapLegalFiles(array $config): array {
    $private='/var/www/u3753675/data/myvocaldiary-private';
    $root=realpath($config['legalDocumentDirectory']??'');
    if($root===false||is_link($config['legalDocumentDirectory']??'')||!str_starts_with($root,$private.'/'))throw new RuntimeException('Approved legal directory unavailable');
    $files=[];
    foreach(MVD_BOOTSTRAP_LEGAL_HASHES as $type=>$expected){
        $path=$root.'/'.$type.'/'.MVD_BOOTSTRAP_LEGAL_VERSION.'.txt';
        $real=realpath($path);
        if($real===false||is_link($path)||!str_starts_with($real,$root.'/')||!is_file($real))throw new RuntimeException('Approved legal document missing: '.$type);
        $actual=hash_file('sha256',$real);
        if(!is_string($actual)||!hash_equals($expected,$actual))throw new RuntimeException('Approved legal document digest mismatch: '.$type);
        $bytes=file_get_contents($real);
        if(!is_string($bytes)||$bytes===''||!preg_match('//u',$bytes))throw new RuntimeException('Invalid approved legal document: '.$type);
        $files[$type]=['path'=>$real,'sha256'=>$actual,'bytes'=>$bytes];
    }
    return $files;
}

function assertApprovedBootstrapLegalDocuments(array $config): void {
    approvedBootstrapLegalFiles($config);
}

function publishBootstrapLegalDocuments(PDO $pdo,array $config): void {
    $files=approvedBootstrapLegalFiles($config);
    $registry=new \\SharedPlatform\\Consent\\DocumentRegistry($pdo,'myvocaldiary');
    $required=['terms'=>true,'privacy'=>false,'personal_data_consent'=>true,'cookies'=>false];
    foreach($files as $type=>$file){
        $registry->publish($type,MVD_BOOTSTRAP_LEGAL_VERSION,$file['sha256'],$required[$type]);
    }
    $current=$registry->current();
    $byType=[];
    foreach($current as $document)$byType[$document['document_type']]=$document;
    foreach(MVD_BOOTSTRAP_LEGAL_HASHES as $type=>$expected){
        $document=$byType[$type]??null;
        if(!is_array($document)||($document['document_version']??null)!==MVD_BOOTSTRAP_LEGAL_VERSION||!hash_equals($expected,(string)($document['document_digest']??'')))throw new RuntimeException('Legal registry verification failed: '.$type);
    }
}
