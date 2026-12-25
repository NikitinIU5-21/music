<?php
declare(strict_types=1);
namespace MyVocalDiary;

use SharedPlatform\Notification\TelegramLink;

final class TelegramNotificationLink
{
    public function __construct(private TelegramLink $link,private ?\SharedPlatform\Notification\PdoTelegramStore $store=null){}
    public static function fromConfig(array $c):self
    {
        if(($c['applicationId']??null)!=='myvocaldiary'||($c['telegramEnabled']??true)!==true)throw new \RuntimeException('Telegram unavailable');
        $keys=[];
        foreach(['telegramNotificationCodeKey','telegramNotificationLookupKey','telegramNotificationEncryptionKey'] as $name){
            if(!is_string($c[$name]??null)||!preg_match('/\A[a-f0-9]{64}\z/D',$c[$name]))throw new \RuntimeException('Invalid notification key');
            $keys[$name]=hex2bin($c[$name]);
        }
        if(count(array_unique($keys))!==3)throw new \RuntimeException('Notification keys must differ');
        $id=$c['telegramNotificationKeyId'];
        $resolver=static function(string $keyId)use($id,$keys):string{
            if(!hash_equals($id,$keyId))throw new \RuntimeException('Unknown notification key');
            return $keys['telegramNotificationEncryptionKey'];
        };
        $store=new \SharedPlatform\Notification\PdoTelegramStore(Database::connect($c['database']),$c['applicationId'],(string)$c['telegramBotId'],$id,$resolver,$keys['telegramNotificationLookupKey']);
        return new self(new TelegramLink($store,$c['applicationId'],$c['telegramBotUsername'],(int)$c['telegramBotId'],$c['telegramWebhookSecret'],$keys['telegramNotificationCodeKey']),$store);
    }
    public function exportRecipient(string $subject):?string
    {
        if($this->store===null)throw new \LogicException('Store unavailable');
        return $this->store->getDestination($subject);
    }
    public function linked(string $subject):bool
    {
        if($this->store===null)throw new \LogicException('Store unavailable');
        return $this->store->getDestination($subject)!==null;
    }
    public function unlink(array $context):bool
    {
        if($this->store===null)throw new \LogicException('Store unavailable');
        return $this->store->unlink($context);
    }
    public function begin(array $trustedContext):array
    {
        $result=$this->link->begin($trustedContext);
        if(($result['issued']??false)!==true)return $result;
        $url=$result['url'];
        parse_str((string)parse_url($url,PHP_URL_QUERY),$query);
        $payload=TelegramStartRouter::notificationPayload($query['start']??'');
        $result['url']=strtok($url,'?').'?start='.$payload;
        return $result;
    }
    public function claim(array $update,string $secret):array
    {
        $route=TelegramStartRouter::route($update);
        if($route['channel']!=='notification')return ['claimed'=>false];
        return $this->link->claim($route['update'],$secret);
    }
    public function confirm(array $input,array $trustedContext):array
    {
        return $this->link->confirm($input,$trustedContext);
    }
}
