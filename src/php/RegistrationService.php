<?php
declare(strict_types=1);
namespace MyVocalDiary;

use SharedPlatform\Auth\DeferredRegistration;

final class RegistrationService
{
    public function __construct(private DeferredRegistration $auth,private array $documents){}
    public function begin(array $input,string $source):array
    {
        $role=$input['role']??null;
        if(!in_array($role,['teacher','student','both'],true))
            throw new \InvalidArgumentException('Invalid role');
        if(!is_string($input['password']??null)||($input['passwordRepeat']??null)!==$input['password'])
            throw new \InvalidArgumentException('Passwords must match');
        $accepted=RegistrationConsent::validate($input['consents']??[],$this->documents);
        $choices=$input['consents'];
        return $this->auth->begin(['displayName'=>$input['displayName']??null,'password'=>$input['password']],$source,
            static function(\PDO $pdo,string $app,string $subject)use($role,$accepted,$choices):void{
                (new \SharedPlatform\Consent\ConsentService($pdo,$app))->acceptRegistration($subject,$choices);
                (new RegistrationProfileStore($pdo,$app))->save($subject,$role,$accepted);
            });
    }
}
