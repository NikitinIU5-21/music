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
        $choices=$input['consents']??[];
        if(!is_array($choices))throw new \InvalidArgumentException('Invalid consents');
        return $this->auth->begin(['displayName'=>$input['displayName']??null,'password'=>$input['password']],$source,
            static function(\PDO $pdo,string $app,string $subject)use($role,$choices):void{
                $docs=(new \SharedPlatform\Consent\DocumentRegistry($pdo,$app))->current();
                $required=[];
                foreach($docs as $doc)if((int)$doc['required_for_registration']===1)$required[]=$doc['document_type'];
                foreach(['terms','personal_data_consent'] as $type)if(!in_array($type,$required,true))throw new \RuntimeException('Required legal document not configured');
                (new \SharedPlatform\Consent\ConsentService($pdo,$app))->acceptRegistration($subject,$choices);
                (new RegistrationProfileStore($pdo,$app))->save($subject,$role);
            });
    }
}
