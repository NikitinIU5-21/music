<?php
declare(strict_types=1);
namespace MyVocalDiary;

use SharedPlatform\Auth\{SessionService,PdoSessionStore,PdoOnboardingSessionStore};

final class AccountSession
{
    private SessionService $auth;
    private PdoOnboardingSessionStore $onboarding;
    public function __construct(\PDO $pdo,private string $app)
    {
        $this->auth=new SessionService(new PdoSessionStore($pdo),$app);
        $this->onboarding=new PdoOnboardingSessionStore($pdo);
    }
    public function scope(array $session):string
    {
        if(isset($session['authToken']))return $this->auth->verify($session['authToken'])!==null?'authenticated':'guest';
        if(is_string($session['onboardingToken']??null)&&$this->onboarding->resolve($this->app,$session['onboardingToken'])!==null)return 'onboarding';
        return 'guest';
    }
    public function subject(array $session):?string
    {
        if(isset($session['authToken']))return $this->auth->verify($session['authToken'])['subjectId']??null;
        if(is_string($session['onboardingToken']??null))
            return $this->onboarding->resolve($this->app,$session['onboardingToken'])['subjectId']??null;
        return null;
    }
    public function revoke(array $session):void
    {
        $this->auth->revoke($session['authToken']??null);
        if(is_string($session['onboardingToken']??null))$this->onboarding->revoke($this->app,$session['onboardingToken']);
    }
}
