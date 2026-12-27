<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=UTF-8');
try {
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);exit;}
    $path=getenv('MVD_PRIVATE_CONFIG');
    if(!$path||!is_file($path)||empty($_SERVER['HTTPS'])||$_SERVER['HTTPS']==='off'){http_response_code(503);exit;}
    $c=require $path;
    if(($c['registrationEnabled']??false)!==true||($c['legalDocumentsPublished']??false)!==true||($c['telegramEnabled']??false)!==true||($c['applicationId']??null)!=='myvocaldiary'){http_response_code(503);exit;}
    require __DIR__.'/../vendor/autoload.php';
    \MyVocalDiary\RuntimeAdmission::withRuntime($c, static function() use ($c): void {
    $secret=$c['telegramWebhookSecret']??'';
    $provided=$_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN']??'';
    if(!\SharedPlatform\Auth\TelegramContactProof::webhookAuthenticated($secret,$provided)){http_response_code(403);exit;}
    $raw=file_get_contents('php://input',false,null,0,65537);
    if(strlen($raw)>65536){http_response_code(413);exit;}
    $update=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if(!is_array($update)){http_response_code(400);exit;}
    $token=$c['telegramBotToken']??null;
    if(!is_string($token)||!preg_match('/\A([1-9][0-9]{0,15}):[A-Za-z0-9_-]+\z/D',$token,$bot)||!hash_equals((string)($c['telegramBotId']??''),$bot[1]))throw new RuntimeException('Bot identity mismatch');
    $route=\MyVocalDiary\TelegramStartRouter::route($update);
    if($route['channel']==='notification'){
        $m=$update['message'];
        foreach(['forward_origin','forward_from','forward_from_chat','forward_sender_name','forward_date','is_automatic_forward','via_bot'] as $field)
            if(isset($m[$field])){echo '{"ok":true}';exit;}
        $link=\MyVocalDiary\TelegramNotificationLink::fromConfig($c);
        $result=$link->claim($update,$provided);
        if(($result['claimed']??false)===true){
            $send=\SharedPlatform\Notification\Transports::telegram($c['telegramBotToken']);
            if(!$send(['channel'=>'telegram','kind'=>'system','destination'=>$result['chatId'],'subject'=>'Подключение уведомлений MyVocalDiary','body'=>'Код подтверждения: '.$result['code']])){
                http_response_code(503);exit;
            }
        }
        echo '{"ok":true}';exit;
    }
    if($route['channel']!=='phone'){echo '{"ok":true}';exit;}
    $update=$route['update'];
    foreach(['telegramProofKey','rateLimitKey'] as $key)if(!is_string($c[$key]??null)||!preg_match('/\A[a-f0-9]{64}\z/D',$c[$key]))throw new RuntimeException('Invalid key');
    if(hash_equals($c['telegramProofKey'],$c['rateLimitKey']))throw new RuntimeException('Keys must differ');
    $pdo=\MyVocalDiary\Database::connect($c['database']);
    $app=$c['applicationId'];
    $store=new \SharedPlatform\Auth\PdoTelegramPhoneProofStore($pdo,$app,$c['telegramBotId'],hex2bin($c['telegramProofKey']));
    $guard=new \SharedPlatform\Auth\TelegramProofRateGuard(new \SharedPlatform\Security\RateLimiter(new \SharedPlatform\Security\PdoRateLimitStore($pdo,$app),$app,hex2bin($c['rateLimitKey'])));
    $send=\SharedPlatform\Notification\Transports::telegramContactRequest($c['telegramBotToken']);
    $handler=new \SharedPlatform\Auth\TelegramPhoneWebhook($store,$secret,$send,static fn(string $chat):bool=>$guard->allowChat($chat));
    $handler->handle($provided,$update);
    echo '{"ok":true}';
    });
} catch(JsonException $e){http_response_code(400);}
catch(Throwable $e){error_log('MyVocalDiary Telegram webhook unavailable');http_response_code(503);}
