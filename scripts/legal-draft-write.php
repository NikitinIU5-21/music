<?php
declare(strict_types=1);
require_once __DIR__.'/legal-draft.php';
// Drafts only: exclusive files in a new private directory, never in the publication tree.
function writeLegalDrafts(string $parent,array $drafts): array {
    $root=realpath($parent);
    if($root===false||!is_dir($root)||is_link($parent)||(fileperms($root)&0777)!==0700) throw new RuntimeException('Private directory required');
    $types=['terms','privacy','personal_data_consent','cookies'];
    foreach($types as $type){
        $body=$drafts[$type]??null;
        if(!is_string($body)||!preg_match('//u',$body)||str_contains($body,'{{')||!str_contains($body,'НЕ ДЛЯ ПУБЛИКАЦИИ')) throw new RuntimeException('Invalid draft');
    }
    $dir=$root.'/draft-'.bin2hex(random_bytes(12));
    $old=umask(0077);
    try {
        if(!mkdir($dir,0700)) throw new RuntimeException('Cannot create draft directory');
        $hashes=[];
        foreach($types as $type){
            $file=$dir.'/'.$type.'.txt';
            $body=$drafts[$type];
            $fp=fopen($file,'xb');
            if($fp===false) throw new RuntimeException('Cannot create draft');
            try { if(fwrite($fp,$body)!==strlen($body)||!fflush($fp)) throw new RuntimeException('Incomplete write'); }
            finally { fclose($fp); }
            if(!chmod($file,0600)||hash_file('sha256',$file)!==hash('sha256',$body)) throw new RuntimeException('Verification failed');
            $hashes[$type]=hash('sha256',$body);
        }
        return ['directory'=>$dir,'sha256'=>$hashes];
    } finally { umask($old); }
}
