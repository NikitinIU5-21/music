<?php
declare(strict_types=1);
namespace MyVocalDiary;
use SharedPlatform\Auth\{PdoTelegramPhoneProofStore,TelegramProofRateGuard,TelegramProofIssuer,VerifiedRegistration,PdoOnboardingSessionStore,TelegramPhoneWebhook};

final class TelegramRegistration
{
    public function __construct(private PdoTelegramPhoneProofStore $store,private TelegramProofRateGuard $guard,private TelegramProofIssuer $issuer,private VerifiedRegistration $activation,private PdoOnboardingSessionStore $sessions){}
    public function issue(string $token,string $phone,string $source):?array
    {
        if(!$this->sessions->resolve('myvocaldiary',$token))return null;
        return $this->issuer->issue($source,hash('sha256',$token),$phone,'registration');
    }
    public function finish(string $token,string $challenge,string $phone,string $source):array
    {
        if(!$this->guard->allowFinish($source))return ['activated'=>false];
        return $this->activation->activateTelegram($token,$challenge,$phone,$this->store,$source);
    }
}
