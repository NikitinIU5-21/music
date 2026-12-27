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
        $keyId=$config['contactKeyId']??null;
        $encryption=$config['contactEncryptionKey']??null;
        $lookup=$config['contactLookupKey']??null;
        if($app!=='myvocaldiary'||!is_string($key)||!preg_match('/\A[a-f0-9]{64}\z/D',$key)||
            !is_string($keyId)||$keyId===''||!is_string($encryption)||!preg_match('/\A[a-f0-9]{64}\z/D',$encryption)||
            !is_string($lookup)||!preg_match('/\A[a-f0-9]{64}\z/D',$lookup)||count(array_unique([$key,$encryption,$lookup]))!==3)
            throw new \RuntimeException('Invalid private registration configuration');
        $pdo=Database::connect($config['database']);
        $limiter=new RateLimiter(new PdoRateLimitStore($pdo,$app),$app,hex2bin($key));
        $guard=new RegistrationRateGuard($limiter);
        $auth=new DeferredRegistration(new PdoAccountStore($pdo),$app,['mode'=>'open','allowAdminCreation'=>false],8,3600,$guard,604800);
        return new RegistrationService($auth,$keyId,hex2bin($encryption),hex2bin($lookup));
    }
    public static function resume(array $config):\SharedPlatform\Auth\OnboardingResume
    {
        if(($config['registrationEnabled']??false)!==true||($config['applicationId']??null)!=='myvocaldiary')
            throw new \RuntimeException('Registration disabled');
        $rateKey=$config['rateLimitKey']??null;$dummy=$config['dummyPasswordHash']??null;
        if(!is_string($rateKey)||!preg_match('/\A[a-f0-9]{64}\z/D',$rateKey)||!is_string($dummy))
            throw new \RuntimeException('Invalid continuation configuration');
        $app=$config['applicationId'];$pdo=Database::connect($config['database']);
        $limiter=new RateLimiter(new PdoRateLimitStore($pdo,$app),$app,hex2bin($rateKey));
        $guard=new RegistrationRateGuard($limiter);
        return new \SharedPlatform\Auth\OnboardingResume(new \SharedPlatform\Auth\PdoOnboardingSessionStore($pdo),$app,$guard,$dummy,3600);
    }
    public static function contacts(array $config,bool $emailLink=false):ContactConfirmation
    {
        if(($config['registrationEnabled']??false)!==true||($config['applicationId']??null)!=='myvocaldiary')
            throw new \RuntimeException('Registration disabled');
        $keys=[];
        foreach(['rateLimitKey','contactCodeKey','contactLookupKey','contactEncryptionKey'] as $name){
            $value=$config[$name]??null;
            if(!is_string($value)||!preg_match('/\A[a-f0-9]{64}\z/D',$value))
                throw new \RuntimeException('Invalid private key configuration');
            $keys[$name]=hex2bin($value);
        }
        if(count(array_unique($keys))!==4)throw new \RuntimeException('Keys must be distinct');
        $deliver=$config['deliverContactCode']??null;
        if($emailLink)$deliver=$config['deliverRegistrationEmail']??\Closure::fromCallable(new RegistrationEmailDelivery($config['origin']??'', $config['registrationSmtpPassword']??''));
        $keyId=$config['contactKeyId']??null;
        if(!$deliver instanceof \Closure||!is_string($keyId)||$keyId==='')throw new \RuntimeException('Delivery not configured');
        $app=$config['applicationId'];
        $pdo=Database::connect($config['database']);
        $guard=new RegistrationRateGuard(new RateLimiter(new PdoRateLimitStore($pdo,$app),$app,$keys['rateLimitKey']));
        $issuer=new \SharedPlatform\Auth\RegistrationClaimIssuer(new \SharedPlatform\Auth\PdoRegistrationClaimStore($pdo),$app,$keys['contactCodeKey'],$keys['contactLookupKey'],$keys['contactEncryptionKey'],$keyId,$deliver,$guard,$emailLink);
        $resolver=static function(string $id)use($keyId,$keys):string{
            if(!hash_equals($keyId,$id))throw new \RuntimeException('Unknown key');
            return $keys['contactEncryptionKey'];
        };
        $activation=new \SharedPlatform\Auth\VerifiedRegistration($pdo,$app,$keys['contactCodeKey'],$keys['contactLookupKey'],$keyId,$resolver,['mode'=>'open'],8,$guard,$emailLink);
        $profiles=$emailLink ? new \SharedPlatform\Auth\ProfileService(new \SharedPlatform\Auth\PdoAccountStore($pdo),$app,$keyId,$resolver,$keys['contactLookupKey']) : null;
        return new ContactConfirmation($issuer,new \SharedPlatform\Auth\PdoOnboardingSessionStore($pdo),$activation,$profiles,$app);
    }
    public static function login(array $config):LoginService
    {
        if(($config['registrationEnabled']??false)!==true||($config['applicationId']??null)!=='myvocaldiary')
            throw new \RuntimeException('Authentication disabled');
        $keys=[];
        foreach(['rateLimitKey','contactLookupKey','contactEncryptionKey'] as $name){
            $value=$config[$name]??null;
            if(!is_string($value)||!preg_match('/\A[a-f0-9]{64}\z/D',$value))throw new \RuntimeException('Invalid private key');
            $keys[$name]=hex2bin($value);
        }
        if(count(array_unique($keys))!==3)throw new \RuntimeException('Keys must be distinct');
        $keyId=$config['contactKeyId']??null;
        $dummy=$config['dummyPasswordHash']??null;
        if(!is_string($keyId)||$keyId===''||!is_string($dummy))throw new \RuntimeException('Invalid authentication configuration');
        $resolver=static function(string $id)use($keyId,$keys):string{
            if(!hash_equals($keyId,$id))throw new \RuntimeException('Unknown key');
            return $keys['contactEncryptionKey'];
        };
        $app=$config['applicationId'];
        $pdo=Database::connect($config['database']);
        $limiter=new RateLimiter(new PdoRateLimitStore($pdo,$app),$app,$keys['rateLimitKey']);
        $store=new PdoAccountStore($pdo);
        $guard=new RegistrationRateGuard($limiter);
        $verified=new \SharedPlatform\Auth\ContactPasswordLogin($store,$app,$keyId,$resolver,$keys['contactLookupKey'],$dummy);
        $pending=new \SharedPlatform\Auth\PendingContactPasswordLogin(
            $store,new \SharedPlatform\Auth\PdoOnboardingSessionStore($pdo),$app,$keyId,$resolver,
            $keys['contactLookupKey'],$dummy,$guard,3600
        );
        return new LoginService($verified,$pending,$limiter);
    }
    public static function recovery(array $config):RecoveryService
    {
        if(($config['registrationEnabled']??false)!==true||($config['applicationId']??null)!=='myvocaldiary')
            throw new \RuntimeException('Recovery disabled');
        $keys=[];
        foreach(['rateLimitKey','contactLookupKey','contactEncryptionKey'] as $name){
            $value=$config[$name]??null;
            if(!is_string($value)||!preg_match('/\A[a-f0-9]{64}\z/D',$value))throw new \RuntimeException('Invalid private key');
            $keys[$name]=hex2bin($value);
        }
        if(count(array_unique($keys))!==3)throw new \RuntimeException('Keys must be distinct');
        $keyId=$config['contactKeyId']??null;
        $deliver=$config['deliverPasswordReset']??null;
        $url=$config['passwordResetUrl']??null;
        if(!is_string($keyId)||$keyId===''||!$deliver instanceof \Closure||!is_string($url)||!str_starts_with($url,'https://')||str_contains($url,'#')||str_contains($url,'?'))
            throw new \RuntimeException('Recovery not configured');
        $app=$config['applicationId'];
        $pdo=Database::connect($config['database']);
        $store=new PdoAccountStore($pdo);
        $resolver=static function(string $id)use($keyId,$keys):string{
            if(!hash_equals($keyId,$id))throw new \RuntimeException('Unknown key');
            return $keys['contactEncryptionKey'];
        };
        $profiles=new \SharedPlatform\Auth\ProfileService($store,$app,$keyId,$resolver,$keys['contactLookupKey']);
        $reset=new \SharedPlatform\Auth\PasswordReset($store,$app,900,null,8);
        $recovery=new \SharedPlatform\Auth\AccountRecovery($profiles,$reset,static fn(array $issued):string=>$url.'?token='.$issued['token'],$deliver);
        return new RecoveryService($recovery,$reset,new RateLimiter(new PdoRateLimitStore($pdo,$app),$app,$keys['rateLimitKey']));
    }

    public static function telegram(array $config):TelegramRegistration
    {
        if(($config['registrationEnabled']??false)!==true||($config['telegramEnabled']??true)!==true||($config['applicationId']??null)!=='myvocaldiary')throw new \RuntimeException('Telegram disabled');
        $keys=[];
        foreach(['rateLimitKey','contactCodeKey','contactLookupKey','contactEncryptionKey','telegramProofKey'] as $name){
            $value=$config[$name]??null;
            if(!is_string($value)||!preg_match('/\A[a-f0-9]{64}\z/D',$value))throw new \RuntimeException('Invalid private key');
            $keys[$name]=hex2bin($value);
        }
        if(count(array_unique($keys))!==5)throw new \RuntimeException('Keys must be distinct');
        $app=$config['applicationId'];$pdo=Database::connect($config['database']);
        $keyId=$config['contactKeyId']??null;
        if(!is_string($keyId)||$keyId==='')throw new \RuntimeException('Invalid key ID');
        $resolver=static function(string $id)use($keyId,$keys):string{
            if(!hash_equals($keyId,$id))throw new \RuntimeException('Unknown key');
            return $keys['contactEncryptionKey'];
        };
        $limiter=new RateLimiter(new PdoRateLimitStore($pdo,$app),$app,$keys['rateLimitKey']);
        $guard=new \SharedPlatform\Auth\TelegramProofRateGuard($limiter);
        $store=new \SharedPlatform\Auth\PdoTelegramPhoneProofStore($pdo,$app,$config['telegramBotId'],$keys['telegramProofKey']);
        $issuer=new \SharedPlatform\Auth\TelegramProofIssuer($store,$guard,$config['telegramBotUsername']);
        $activation=new \SharedPlatform\Auth\VerifiedRegistration($pdo,$app,$keys['contactCodeKey'],$keys['contactLookupKey'],$keyId,$resolver,['mode'=>'open'],8,new RegistrationRateGuard($limiter));
        return new TelegramRegistration($store,$guard,$issuer,$activation,new \SharedPlatform\Auth\PdoOnboardingSessionStore($pdo));
    }

    public static function telegramRecovery(array $config):TelegramRecovery
    {
        if(($config['registrationEnabled']??false)!==true||($config['telegramEnabled']??true)!==true||($config['applicationId']??null)!=='myvocaldiary')throw new \RuntimeException('Recovery disabled');
        $keys=[];
        foreach(['rateLimitKey','contactLookupKey','contactEncryptionKey','telegramProofKey'] as $name){
            $value=$config[$name]??null;
            if(!is_string($value)||!preg_match('/\A[a-f0-9]{64}\z/D',$value))throw new \RuntimeException('Invalid private key');
            $keys[$name]=hex2bin($value);
        }
        if(count(array_unique($keys))!==4)throw new \RuntimeException('Keys must be distinct');
        $app=$config['applicationId'];$pdo=Database::connect($config['database']);
        $keyId=$config['contactKeyId']??null;
        if(!is_string($keyId)||$keyId==='')throw new \RuntimeException('Invalid key ID');
        $resolver=static function(string $id)use($keyId,$keys):string{
            if(!hash_equals($keyId,$id))throw new \RuntimeException('Unknown key');
            return $keys['contactEncryptionKey'];
        };
        $guard=new \SharedPlatform\Auth\TelegramProofRateGuard(new RateLimiter(new PdoRateLimitStore($pdo,$app),$app,$keys['rateLimitKey']));
        $proof=new \SharedPlatform\Auth\PdoTelegramPhoneProofStore($pdo,$app,$config['telegramBotId'],$keys['telegramProofKey']);
        $issuer=new \SharedPlatform\Auth\TelegramProofIssuer($proof,$guard,$config['telegramBotUsername']);
        $profiles=new \SharedPlatform\Auth\ProfileService(new PdoAccountStore($pdo),$app,$keyId,$resolver,$keys['contactLookupKey']);
        $recovery=new \SharedPlatform\Auth\TelegramPasswordRecovery($pdo,$app,$proof,$profiles,static fn()=>true);
        return new TelegramRecovery($issuer,$recovery,$guard);
    }
}
