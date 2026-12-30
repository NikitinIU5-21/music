<?php
declare(strict_types=1);
namespace MyVocalDiary;

final class PersonalExport
{
    public static function auth(\PDO $pdo,array $config,string $subject):array
    {
        $app=$config['applicationId'];
        $keyResolver=static function(string $id)use($config):?string{
            $hex=$config['contactEncryptionKey']??null;
            return $id===($config['contactKeyId']??null)&&is_string($hex)&&preg_match('/\A[a-f0-9]{64}\z/iD',$hex)?hex2bin($hex):null;
        };
        $export=new \SharedPlatform\Auth\PersonalDataExport($app,
            new \SharedPlatform\Auth\PdoAccountLifecycleStore($pdo),$keyResolver,
            static fn(array $scope):bool=>$scope['applicationId']===$app&&$scope['subjectId']===$subject&&$scope['action']==='export_personal_data');
        $data=$export->exportAuth($subject,null);
        if($data===null)throw new \RuntimeException('Account unavailable');
        return $data;
    }
    public static function build(\PDO $pdo,array $config,string $subject):array
    {
        $app=$config['applicationId'];
        $data=self::auth($pdo,$config,$subject);
        $q=$pdo->prepare('SELECT requested_role FROM mvd_registration_profiles WHERE application_id=? AND subject_id=?');
        $q->execute([$app,$subject]);
        $role=$q->fetchColumn();
        if($role===false)throw new \RuntimeException('Profile unavailable');
        $history=new \SharedPlatform\Consent\ConsentLifecycle($pdo,$app);
        $events=[];$after=0;
        do{
            $page=$history->exportPage($subject,$after,100);
            foreach($page as $event){$events[]=$event;$after=(int)$event['event_id'];}
            if(count($events)>10000)throw new \RuntimeException('Export limit exceeded');
        }while(count($page)===100);
        $telegram=[];
        $q=$pdo->prepare('SELECT bot_id,linked_at FROM shared_telegram_bindings WHERE application_id=? AND subject_id=?');
        $q->execute([$app,$subject]);
        foreach($q->fetchAll(\PDO::FETCH_ASSOC) as $binding){
            if((string)$binding['bot_id']!==(string)($config['telegramBotId']??''))throw new \RuntimeException('Unknown Telegram bot in export');
            $recipient=TelegramNotificationLink::fromConfig(array_replace($config,['telegramEnabled'=>true]))->exportRecipient($subject);
            if($recipient===null)throw new \RuntimeException('Telegram binding unavailable');
            $telegram[]=['botId'=>(string)$binding['bot_id'],'chatId'=>$recipient,'linkedAt'=>(int)$binding['linked_at']];
        }
        return ['studentConnections'=>(new StudentConnections($pdo,$app,$subject))->connections(),'telegramBindings'=>$telegram,'schemaVersion'=>2,'exportedAt'=>time(),'auth'=>$data,'role'=>$role,'consentHistory'=>$events];
    }
}
