<?php
declare(strict_types=1);
namespace MyVocalDiary;
use SharedPlatform\Auth\{TelegramProofIssuer,TelegramPasswordRecovery,TelegramProofRateGuard};

final class TelegramRecovery
{
    public function __construct(private TelegramProofIssuer $issuer,private TelegramPasswordRecovery $recovery,private TelegramProofRateGuard $guard){}
    public function issue(string $binding,string $phone,string $source):?array
    {
        return $this->issuer->issue($source,$binding,$phone,'recovery');
    }
    public function finish(string $binding,string $challenge,string $phone,string $source):?array
    {
        if(!$this->guard->allowFinish($source))return null;
        return $this->recovery->issue($challenge,$binding,$phone);
    }
}
