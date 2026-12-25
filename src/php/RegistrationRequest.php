<?php
declare(strict_types=1);
namespace MyVocalDiary;

final class RegistrationRequest
{
    public static function parse(array $server,string $body,string $origin,string $csrf):array
    {
        if(($server['REQUEST_METHOD']??'')!=='POST'||($server['HTTP_ORIGIN']??'')!==$origin)
            throw new \InvalidArgumentException('Invalid request origin or method');
        if(strtolower(trim(explode(';',$server['CONTENT_TYPE']??'')[0]))!=='application/json'||strlen($body)>16384)
            throw new \InvalidArgumentException('Invalid request body');
        $provided=$server['HTTP_X_CSRF_TOKEN']??'';
        if(!preg_match('/\A[a-f0-9]{64}\z/D',$csrf)||!is_string($provided)||!hash_equals($csrf,$provided))
            throw new \InvalidArgumentException('Invalid request token');
        $source=$server['REMOTE_ADDR']??'';
        if(!filter_var($source,FILTER_VALIDATE_IP))throw new \InvalidArgumentException('Invalid source');
        $input=json_decode($body,true,16,JSON_THROW_ON_ERROR);
        if(!is_array($input)||array_is_list($input))throw new \InvalidArgumentException('Invalid registration payload');
        return ['input'=>$input,'source'=>$source];
    }
}
