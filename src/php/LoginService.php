<?php
declare(strict_types=1);
namespace MyVocalDiary;

use SharedPlatform\Auth\{ContactPasswordLogin,PendingContactPasswordLogin};
use SharedPlatform\Security\RateLimiter;

final class LoginService
{
    public function __construct(
        private ContactPasswordLogin $auth,
        private PendingContactPasswordLogin $pending,
        private RateLimiter $limiter
    ){}
    public function login(array $input,string $source):array
    {
        $deny=['authenticated'=>false,'onboarding'=>false];
        if(!$this->limiter->consume('login.source',$source,10,600)['allowed'])return $deny;
        $contact=$input['contact']??null;
        $password=$input['password']??null;
        if(!is_string($contact)||strlen($contact)>254||!is_string($password)||strlen($password)>1024)return $deny;
        $contact=trim($contact);
        $channel=str_contains($contact,'@')?'email':'phone';
        $contact=$channel==='email'?strtolower($contact):preg_replace('/[ ()-]/','',$contact);
        if($contact===''||preg_match('/[\x00-\x1f\x7f]/',$contact)||!preg_match('//u',$contact))return $deny;
        if(!$this->limiter->consume('login.contact',$contact,10,600)['allowed'])return $deny;
        $credentials=['channel'=>$channel,'contact'=>$contact,'password'=>$password];
        $authenticated=$this->auth->login($credentials);
        if($authenticated['authenticated']??false)return $authenticated;
        return $this->pending->login($source,$channel,$contact,$password);
    }
}
