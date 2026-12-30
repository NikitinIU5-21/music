<?php
declare(strict_types=1);
namespace MyVocalDiary;

/** Session-scoped proof state; does not modify account contacts. */
final class ProfileContactChallenge
{
    private const TTL=600;
    public static function issue(array &$session,string $subject,string $channel,string $contact):array
    {
        if($subject===''||!in_array($channel,['email','phone'],true))throw new \InvalidArgumentException('Invalid contact');
        $contact=trim($contact);
        if($channel==='email'){
            $contact=strtolower($contact);
            if(strlen($contact)>254||!filter_var($contact,FILTER_VALIDATE_EMAIL))throw new \InvalidArgumentException('Invalid contact');
        }elseif(!preg_match('/\A\+[1-9][0-9]{6,14}\z/D',$contact))throw new \InvalidArgumentException('Invalid contact');
        $previous=$session['profileContactChallenge']??null;
        if(is_array($previous)&&($previous['issuedAt']??0)>time()-60)throw new \DomainException('contact_rate_limited');
        $proof=bin2hex(random_bytes(32));
        $session['profileContactChallenge']=['subject'=>$subject,'channel'=>$channel,'contact'=>$contact,'digest'=>hash('sha256',$proof),'issuedAt'=>time(),'expiresAt'=>time()+self::TTL];
        return ['proof'=>$proof,'contact'=>$contact,'expiresAt'=>$session['profileContactChallenge']['expiresAt']];
    }
    public static function consume(array &$session,string $subject,string $channel,string $proof):?string
    {
        $state=$session['profileContactChallenge']??null;
        if(!is_array($state)||$state['subject']!==$subject||$state['channel']!==$channel||$state['expiresAt']<=time()||
            !preg_match('/\A[a-f0-9]{64}\z/D',$proof)||!hash_equals($state['digest'],hash('sha256',$proof)))return null;
        unset($session['profileContactChallenge']);
        return $state['contact'];
    }
}
