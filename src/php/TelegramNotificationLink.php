<?php
declare(strict_types=1);
namespace MyVocalDiary;

use SharedPlatform\Notification\TelegramLink;

final class TelegramNotificationLink
{
    public function __construct(private TelegramLink $link){}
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
