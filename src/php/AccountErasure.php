<?php
declare(strict_types=1);
namespace MyVocalDiary;

/** Trusted worker adapter. Never expose through a public HTTP route. */
final class AccountErasure
{
    public function __construct(private \PDO $pdo,private string $app,private \Closure $policy){}
    public function run(string $subject,string $requestId):bool
    {
        $scope=['applicationId'=>$this->app,'subjectId'=>$subject,'requestId'=>$requestId];
        $store=new \SharedPlatform\Auth\PdoAccountLifecycleStore($this->pdo);
        $allowed=function(array $s)use($store,$scope):bool{
            if($s!==$scope||($this->policy)($s)!==true)return false;
            $request=$store->getRequest($s);
            if(($request['requestId']??null)!==$s['requestId']||($request['accountStatus']??null)!=='disabled')return false;
            $q=$this->pdo->prepare('SELECT 1 FROM shared_auth_preservation_holds WHERE application_id=? AND subject_id=? LIMIT 1');
            $q->execute([$s['applicationId'],$s['subjectId']]);
            return $q->fetchColumn()===false;
        };
        $consent=new \SharedPlatform\Consent\ConsentDeletionStep($this->pdo,$this->app,$allowed);
        $step=$consent->definition();
        if(!$step['run']($scope))return false;
        $guard=$consent->finalEraseGuard();
        $final=new \SharedPlatform\Auth\PdoAccountLifecycleStore($this->pdo,
            function(array $s,\PDO $pdo)use($guard):bool{
                if(!$guard($s,$pdo))return false;
                $q=$pdo->prepare('DELETE FROM mvd_registration_profiles WHERE application_id=? AND subject_id=?');
                $q->execute([$s['applicationId'],$s['subjectId']]);
                $q=$pdo->prepare('DELETE FROM shared_auth_onboarding_sessions WHERE application_id=? AND subject_id=?');
                $q->execute([$s['applicationId'],$s['subjectId']]);
                return true;
            });
        return $final->erase($scope);
    }
}
