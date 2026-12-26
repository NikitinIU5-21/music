<?php
declare(strict_types=1);
require __DIR__.'/legal-draft-write.php';
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
try {
    $home=getenv('HOME');
    if($home!=='/var/www/u3753675/data') throw new RuntimeException('Unexpected server home');
    $private=$home.'/myvocaldiary-private';
    $policyPath=$private.'/legal-policy-input.json';
    if(is_link($policyPath)||!is_file($policyPath)||(fileperms($policyPath)&0777)!==0600) throw new RuntimeException('Private policy input required');
    $policy=json_decode(file_get_contents($policyPath),true,512,JSON_THROW_ON_ERROR);
    $source=$home.'/www/mysportdiary.ru/legal/terms.html';
    if(is_link($source)||!is_file($source)||!is_readable($source)) throw new RuntimeException('Approved operator source unavailable');
    $html=file_get_contents($source);
    if($html===false) throw new RuntimeException('Operator source unavailable');
    $drafts=renderLegalDrafts(__DIR__.'/../docs/legal-drafts',operatorFields($html)+legalPolicyFields($policy));
    $result=writeLegalDrafts($private.'/legal-drafts',$drafts);
    echo json_encode($result,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
} catch(Throwable $e) {
    // Do not log exceptions that might include private input.
    fwrite(STDERR,"LEGAL_DRAFT_GENERATION_FAILED\n");
    exit(1);
}
