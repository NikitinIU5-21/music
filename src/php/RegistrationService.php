<?php
declare(strict_types=1);
namespace MyVocalDiary;

use SharedPlatform\Auth\{DeferredRegistration,PdoAccountStore,ProfileService};

final class RegistrationService
{
    public function __construct(
        private DeferredRegistration $auth,
        private string $contactKeyId,
        private string $contactEncryptionKey,
        private string $contactLookupKey
    ) {
        if($contactKeyId===''||strlen($contactEncryptionKey)!==32||strlen($contactLookupKey)!==32)
            throw new \InvalidArgumentException('Invalid pending contact configuration');
    }
    public function begin(array $input,string $source):array
    {
        $role=$input['role']??null;
        if(!in_array($role,['teacher','student','both'],true))
            throw new \InvalidArgumentException('Invalid role');
        if(!is_string($input['password']??null)||($input['passwordRepeat']??null)!==$input['password'])
            throw new \InvalidArgumentException('Passwords must match');
        $contact=$input['contact']??null;
        if(!is_string($contact)||strlen($contact)>254||!preg_match('//u',$contact)||preg_match('/[\x00-\x1f\x7f]/',$contact))
            throw new \InvalidArgumentException('Invalid registration contact');
        $contact=trim($contact);
        $channel=str_contains($contact,'@')?'email':'phone';
        if($channel==='email'){
            if(!filter_var($contact,FILTER_VALIDATE_EMAIL))throw new \InvalidArgumentException('Invalid registration contact');
            $contact=strtolower($contact);
        }else{
            $contact=preg_replace('/[ ()-]/','',$contact);
            if(!preg_match('/\A\+[1-9][0-9]{7,14}\z/D',$contact))throw new \InvalidArgumentException('Phone must use international format');
        }
        $choices=$input['consents']??[];
        if(!is_array($choices))throw new \InvalidArgumentException('Invalid consents');
        $keyId=$this->contactKeyId;$encryptionKey=$this->contactEncryptionKey;$lookupKey=$this->contactLookupKey;
        return $this->auth->begin(['displayName'=>$input['displayName']??null,'password'=>$input['password']],$source,
            static function(\PDO $pdo,string $app,string $subject)use($role,$choices,$channel,$contact,$keyId,$encryptionKey,$lookupKey):void{
                $docs=(new \SharedPlatform\Consent\DocumentRegistry($pdo,$app))->current();
                $required=[];
                foreach($docs as $doc)if((int)$doc['required_for_registration']===1)$required[]=$doc['document_type'];
                foreach(['terms','personal_data_consent'] as $type)if(!in_array($type,$required,true))throw new \RuntimeException('Required legal document not configured');
                (new \SharedPlatform\Consent\ConsentService($pdo,$app))->acceptRegistration($subject,$choices);
                (new RegistrationProfileStore($pdo,$app))->save($subject,$role);
                $profiles=new ProfileService(new PdoAccountStore($pdo),$app,$keyId,
                    static function(string $id)use($keyId,$encryptionKey):string{
                        if(!hash_equals($keyId,$id))throw new \RuntimeException('Unknown key');
                        return $encryptionKey;
                    },$lookupKey);
                if($profiles->setPendingContact($subject,$channel,$contact,true)===null)
                    throw new \RuntimeException('Pending contact already claimed');
            });
    }
}
