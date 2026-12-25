<?php
declare(strict_types=1);
namespace MyVocalDiary;

final class LegalDocumentStore
{
    public function __construct(private string $directory){}
    public function read(string $type,string $version,string $digest):string
    {
        foreach([$type,$version] as $part){
            if(!preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_-]{0,63}\z/D',$part))
                throw new \InvalidArgumentException('Invalid document identifier');
        }
        if(!preg_match('/\A[a-f0-9]{64}\z/D',$digest))
            throw new \InvalidArgumentException('Invalid document digest');
        $root=realpath($this->directory);
        if($root===false)throw new \RuntimeException('Legal documents unavailable');
        $path=realpath($root.DIRECTORY_SEPARATOR.$type.DIRECTORY_SEPARATOR.$version.'.txt');
        if($path===false||!str_starts_with($path,$root.DIRECTORY_SEPARATOR)||!is_file($path))
            throw new \RuntimeException('Legal document unavailable');
        $bytes=file_get_contents($path,false,null,0,1048577);
        if($bytes===false||strlen($bytes)>1048576||$bytes===''||!preg_match('//u',$bytes)||!hash_equals($digest,hash('sha256',$bytes)))
            throw new \RuntimeException('Legal document integrity failure');
        return $bytes;
    }
}
