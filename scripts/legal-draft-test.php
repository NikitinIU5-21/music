<?php
declare(strict_types=1);
require __DIR__.'/legal-draft-write.php';
function check(bool $ok):void {if(!$ok)throw new RuntimeException('Assertion failed');}
function rejects(callable $fn):void {try{$fn();}catch(RuntimeException $e){return;}throw new RuntimeException('Expected rejection');}
$fields=operatorFields('<p>Оператор — Тестовый Оператор, физическое лицо</p><p>Адрес для обращений — Тестовый адрес</p><a href="mailto:fixture@example.invalid">mail</a>');
$policy=['PROCESSORS_AND_LOCATIONS'=>'Тестовый получатель','RETENTION_RULES'=>'Тестовый срок','TRANSFER_RULES'=>'Тестовое условие','CONSENT_DURATION'=>'Тестовый период'];
$root=__DIR__.'/../docs/legal-drafts';
rejects(fn()=>legalPolicyFields([]));
rejects(fn()=>operatorFields('missing'));
rejects(fn()=>renderLegalDrafts($root,$fields));
$drafts=renderLegalDrafts($root,$fields+legalPolicyFields($policy));
check(count($drafts)===4);
$parent=sys_get_temp_dir().'/mvd-legal-test-'.bin2hex(random_bytes(12));
check(mkdir($parent,0700));
try {
    $result=writeLegalDrafts($parent,$drafts);
    foreach($drafts as $type=>$body){
        $file=$result['directory'].'/'.$type.'.txt';
        check(file_get_contents($file)===$body);
        check((fileperms($file)&0777)===0600);
        check(hash_file('sha256',$file)===$result['sha256'][$type]);
        check(str_contains($body,'НЕ ДЛЯ ПУБЛИКАЦИИ'));
    }
    $bad=$drafts;$bad['terms']='unmarked';
    rejects(fn()=>writeLegalDrafts($parent,$bad));
} finally {
    foreach(glob($parent.'/draft-*')?:[] as $dir){foreach(glob($dir.'/*.txt')?:[] as $file)unlink($file);rmdir($dir);}
    rmdir($parent);
}
echo "LEGAL_DRAFT_TEST_OK\n";
