<?php
declare(strict_types=1);
namespace MyVocalDiary;

use SharedPlatform\Auth\{RegistrationClaimIssuer,PdoOnboardingSessionStore,VerifiedRegistration,ProfileService};

final class ContactConfirmation
{
    public function __construct(private RegistrationClaimIssuer $issuer,private PdoOnboardingSessionStore $sessions,private VerifiedRegistration $activation,private ?ProfileService $pendingProfiles=null,private string $applicationId=''){}
    public function issue(string $token,string $contact,string $source):array
    {
        $contact=trim($contact);
        $channel=str_contains($contact,'@')?'email':'phone';
        return $this->issuer->issueForOnboarding($this->sessions,$token,$channel,$contact,$source);
    }
    public function issueEmailLink(string $token,string $contact,string $source):array
    {
        $contact=strtolower(trim($contact));
        if($this->pendingProfiles===null||!filter_var($contact,FILTER_VALIDATE_EMAIL))return ['issued'=>false];
        $session=$this->sessions->resolve($this->applicationId,$token);
        $pending=$this->pendingProfiles->findPendingContact('email',$contact);
        if($session===null||$pending===null||$pending['subjectId']!==$session['subjectId'])return ['issued'=>false];
        return $this->issuer->issueForOnboarding($this->sessions,$token,'email',$contact,$source);
    }
    public function confirmEmailLink(string $token,string $claimId,string $credential,string $proof,string $source):array
    {
        if($this->pendingProfiles===null||!preg_match('/\A[a-f0-9]{64}\z/D',$proof))return ['activated'=>false];
        return $this->activation->activate($token,$claimId,$credential,$proof,$source);
    }
    public function confirm(string $token,string $claimId,string $credential,string $code,string $source):array
    {
        if(!preg_match('/\A[0-9]{6}\z/D',$code))return ['activated'=>false];
        return $this->activation->activate($token,$claimId,$credential,$code,$source);
    }
}
