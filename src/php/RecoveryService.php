<?php
declare(strict_types=1);
namespace MyVocalDiary;

use SharedPlatform\Auth\{AccountRecovery,PasswordReset};
use SharedPlatform\Security\RateLimiter;

final class RecoveryService
{
    public function __construct(private AccountRecovery $recovery,private PasswordReset $reset,private RateLimiter $limiter){}
    public function request(array $input,string $source):array
    {
        $generic=['requested'=>true];
        if(!$this->limiter->consume('recovery.source',$source,5,900)['allowed'])return $generic;
        $contact=$input['contact']??null;
        if(!is_string($contact)||strlen($contact)>254||!preg_match('//u',$contact)||preg_match('/[\x00-\x1f\x7f]/',$contact))return $generic;
        $contact=trim($contact);
        $channel=str_contains($contact,'@')?'email':'phone';
        $contact=$channel==='email'?strtolower($contact):preg_replace('/[ ()-]/','',$contact);
        if($contact===''||!$this->limiter->consume('recovery.contact',$contact,3,900)['allowed'])return $generic;
        return $this->recovery->request(['channel'=>$channel,'contact'=>$contact]);
    }
    public function redeem(array $input,string $source):array
    {
        if(!$this->limiter->consume('recovery.redeem',$source,10,900)['allowed'])return ['reset'=>false];
        if(!is_string($input['newPassword']??null)||($input['passwordRepeat']??null)!==$input['newPassword'])return ['reset'=>false];
        return $this->reset->redeem($input);
    }
}
