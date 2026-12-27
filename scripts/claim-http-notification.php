<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('CI')!=='true'||getenv('MVD_SYNTHETIC_TEST_ONLY')!=='yes')throw new RuntimeException('CI only');
require __DIR__.'/../vendor/autoload.php';
$c=require __DIR__.'/http-test-config.php';
try {
    \MyVocalDiary\RuntimeAdmission::withRuntime($c, static function() use ($c,$argv): void {
$pdo=\MyVocalDiary\Database::connect($c['database']);
if($pdo->query('SELECT DATABASE()')->fetchColumn()!=='myvocaldiary_test')throw new RuntimeException('Wrong database');
$url=$argv[1]??'';
if(!preg_match('~\Ahttps://t\.me/SyntheticTestBot\?start=(n_[A-Za-z0-9_-]{43})\z~D',$url,$m))throw new RuntimeException('Invalid synthetic link');
$result=\MyVocalDiary\TelegramNotificationLink::fromConfig($c)->claim(['message'=>['chat'=>['id'=>7654321,'type'=>'private'],'from'=>['id'=>7654321,'is_bot'=>false],'text'=>'/start '.$m[1]]],$c['telegramWebhookSecret']);
if(!($result['claimed']??false))throw new RuntimeException('Claim failed');
echo $result['code'];
    });
} catch (Throwable $e) {
    fwrite(STDERR,"Runtime operation unavailable\n"); exit(1);
}
