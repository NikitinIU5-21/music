<?php
declare(strict_types=1);
namespace MyVocalDiary;

/** Route without granting trust; downstream handlers must authenticate webhook and proof. */
final class TelegramStartRouter
{
    public static function notificationPayload(string $token):string
    {
        if(!preg_match('/\A[a-f0-9]{64}\z/D',$token))throw new \InvalidArgumentException('Invalid token');
        return 'n_'.rtrim(strtr(base64_encode(hex2bin($token)),'+/','-_'),'=');
    }
    public static function route(array $update):array
    {
        $message=$update['message']??null;
        if(!is_array($message))return ['channel'=>'ignore','update'=>$update];
        $text=$message['text']??null;
        // Telegram deep-link payloads are limited to 64 characters.
        if(is_string($text)&&preg_match('/\A\/start n_([A-Za-z0-9_-]{43})\z/D',$text,$match)){
            $bytes=base64_decode(strtr($match[1],'-_','+/').'=',true);
            if($bytes===false||strlen($bytes)!==32||rtrim(strtr(base64_encode($bytes),'+/','-_'),'=')!==$match[1])return ['channel'=>'ignore','update'=>$update];
            $update['message']['text']='/start '.bin2hex($bytes);
            return ['channel'=>'notification','update'=>$update];
        }
        if(is_string($text)&&preg_match('/\A\/start [a-f0-9]{64}\z/D',$text))return ['channel'=>'phone','update'=>$update];
        if(isset($message['contact']))return ['channel'=>'phone','update'=>$update];
        return ['channel'=>'ignore','update'=>$update];
    }
}
