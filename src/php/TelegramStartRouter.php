<?php
declare(strict_types=1);
namespace MyVocalDiary;

/** Route without granting trust; downstream handlers must authenticate webhook and proof. */
final class TelegramStartRouter
{
    public static function route(array $update):array
    {
        $message=$update['message']??null;
        if(!is_array($message))return ['channel'=>'ignore','update'=>$update];
        $text=$message['text']??null;
        // Telegram deep-link payloads are limited to 64 characters.
        if(is_string($text)&&preg_match('/\A\/start n_([a-f0-9]{62})\z/D',$text,$match)){
            $update['message']['text']='/start 00'.$match[1];
            return ['channel'=>'notification','update'=>$update];
        }
        if(is_string($text)&&preg_match('/\A\/start [a-f0-9]{64}\z/D',$text))return ['channel'=>'phone','update'=>$update];
        if(isset($message['contact']))return ['channel'=>'phone','update'=>$update];
        return ['channel'=>'ignore','update'=>$update];
    }
}
