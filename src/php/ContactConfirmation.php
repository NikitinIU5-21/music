<?php
declare(strict_types=1);
namespace MyVocalDiary;

use SharedPlatform\Auth\{RegistrationClaimIssuer,PdoOnboardingSessionStore};

final class ContactConfirmation
{
    public function __construct(private RegistrationClaimIssuer $issuer,private PdoOnboardingSessionStore $sessions){}
    public function issue(string $token,string $contact,string $source):array
    {
        $contact=trim($contact);
        $channel=str_contains($contact,'@')?'email':'phone';
        return $this->issuer->issueForOnboarding($this->sessions,$token,$channel,$contact,$source);
    }
}
