<?php
declare(strict_types=1);
namespace MyVocalDiary;

use SharedPlatform\Auth\{RegistrationClaimIssuer,PdoOnboardingSessionStore,VerifiedRegistration};

final class ContactConfirmation
{
    public function __construct(private RegistrationClaimIssuer $issuer,private PdoOnboardingSessionStore $sessions,private VerifiedRegistration $activation){}
    public function issue(string $token,string $contact,string $source):array
    {
        $contact=trim($contact);
        $channel=str_contains($contact,'@')?'email':'phone';
        return $this->issuer->issueForOnboarding($this->sessions,$token,$channel,$contact,$source);
    }
    public function confirm(string $token,string $claimId,string $credential,string $code,string $source):array
    {
        if(!preg_match('/\A[0-9]{6}\z/D',$code))return ['activated'=>false];
        return $this->activation->activate($token,$claimId,$credential,$code,$source);
    }
}
