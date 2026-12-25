<?php
declare(strict_types=1);
namespace MyVocalDiary;

use SharedPlatform\Auth\{DeferredRegistration,PdoAccountStore,RegistrationRateGuard};
use SharedPlatform\Security\{RateLimiter,PdoRateLimitStore};

final class RegistrationBootstrap
{
    public static function service(array $config):RegistrationService
    {
        if(($config['registrationEnabled']??false)!==true)
            throw new \RuntimeException('Registration disabled');
        $app=$config['applicationId']??null;
        $key=$config['rateLimitKey']??null;
        if($app!=='myvocaldiary'||!is_string($key)||!preg_match('/\A[a-f0-9]{64}\z/D',$key))
            throw new \RuntimeException('Invalid private registration configuration');
        $pdo=Database::connect($config['database']);
        $limiter=new RateLimiter(new PdoRateLimitStore($pdo,$app),$app,hex2bin($key));
        $guard=new RegistrationRateGuard($limiter);
        $auth=new DeferredRegistration(new PdoAccountStore($pdo),$app,['mode'=>'open','allowAdminCreation'=>false],8,3600,$guard);
        return new RegistrationService($auth,$config['legalDocuments']??[]);
    }
}
