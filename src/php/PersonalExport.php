<?php
declare(strict_types=1);
namespace MyVocalDiary;

final class PersonalExport
{
    public static function build(\PDO $pdo,array $config,string $subject):array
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
        return ['schemaVersion'=>1,'exportedAt'=>time(),'auth'=>$data,'role'=>$role,'consentHistory'=>$events];
    }
}
