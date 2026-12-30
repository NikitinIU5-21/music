<?php
declare(strict_types=1);
namespace MyVocalDiary;

use SharedPlatform\Auth\{PdoAccountStore,ProfileService,PdoTelegramPhoneProofStore,TelegramProofIssuer,TelegramProofRateGuard};
use SharedPlatform\Security\{RateLimiter,PdoRateLimitStore};

/** Authenticated ownership proof for existing contacts and verified contact changes. */
final class ProfileContactVerification
{
    public function __construct(private \PDO $pdo,private string $app,private ProfileService $profiles,
        private RateLimiter $limiter,private string $lookupKey,private ?\Closure $deliver=null,
        private ?PdoTelegramPhoneProofStore $telegram=null,private ?TelegramProofIssuer $issuer=null,
        private ?TelegramProofRateGuard $telegramGuard=null,private ?ProfileContactChange $changes=null){}

    public static function fromConfig(\PDO $pdo,array $config,string $channel):self
    {
        $app=$config['applicationId'];$keys=[];
        foreach(['rateLimitKey','contactLookupKey','contactEncryptionKey'] as $name){
            $hex=$config[$name]??null;
            if(!is_string($hex)||!preg_match('/\A[a-f0-9]{64}\z/D',$hex))throw new \RuntimeException('Invalid contact configuration');
            $keys[$name]=hex2bin($hex);
        }
        if(count(array_unique($keys))!==3)throw new \RuntimeException('Invalid contact keys');
        $id=$config['contactKeyId'];
        $profiles=new ProfileService(new PdoAccountStore($pdo),$app,$id,static function(string $key)use($id,$keys):string{
            if($key!==$id)throw new \RuntimeException('Unknown contact key');
            return $keys['contactEncryptionKey'];
        },$keys['contactLookupKey']);
        $limiter=new RateLimiter(new PdoRateLimitStore($pdo,$app),$app,$keys['rateLimitKey']);
        $deliver=null;$store=null;$issuer=null;$guard=null;
        if($channel==='email'){
            $deliver=$config['deliverProfileEmail']??static fn(string $to,string $proof):bool=>
                (new RegistrationEmailDelivery($config['origin'],$config['registrationSmtpPassword']??''))->sendProfileLink($to,$proof);
            if(!$deliver instanceof \Closure)throw new \RuntimeException('Invalid delivery configuration');
        }elseif($channel==='phone'){
            $hex=$config['telegramProofKey']??null;
            if(!is_string($hex)||!preg_match('/\A[a-f0-9]{64}\z/D',$hex)||in_array(hex2bin($hex),$keys,true))throw new \RuntimeException('Invalid Telegram proof key');
            $store=new PdoTelegramPhoneProofStore($pdo,$app,$config['telegramBotId'],hex2bin($hex));
            $guard=new TelegramProofRateGuard($limiter);
            $issuer=new TelegramProofIssuer($store,$guard,$config['telegramBotUsername']);
        }else throw new \InvalidArgumentException('Invalid channel');
        return new self($pdo,$app,$profiles,$limiter,$keys['contactLookupKey'],$deliver,$store,$issuer,$guard,new ProfileContactChange($pdo,$app,$id,$keys['contactEncryptionKey'],$keys['contactLookupKey']));
    }

    /** Caller must authenticate and reauthenticate the session before issuance. */
    public function issue(array &$session,string $subject,string $sessionBinding,string $channel,string $source,?string $newContact=null):array
    {
        if(!in_array($channel,['email','phone'],true))throw new \InvalidArgumentException('Invalid channel');
        $selected=null;
        $rows=$this->profiles->listContacts($subject);
        foreach($rows as $row){
            if($row['channel']!==$channel)continue;
            if($selected===null||$row['isPrimary'])$selected=$row;
            if($row['isPrimary'])break;
        }
        $changing=$newContact!==null;
        $snapshot=[];
        if($changing){
            if($this->changes===null)throw new \DomainException('contact_unavailable');
            $newContact=trim($newContact);
            if($channel==='phone'){
                $newContact=preg_replace('/[ ()-]/','',$newContact);
                if(!preg_match('/\A\+[1-9][0-9]{7,14}\z/D',$newContact))throw new \InvalidArgumentException('Invalid contact');
            }else{
                $newContact=strtolower($newContact);
                if(strlen($newContact)>254||!filter_var($newContact,FILTER_VALIDATE_EMAIL))throw new \InvalidArgumentException('Invalid contact');
            }
            if($selected!==null&&$selected['value']===$newContact)throw new \DomainException('contact_unavailable');
            $snapshot=$this->changes->snapshot($subject,$channel);
            $channelRows=array_values(array_filter($rows,fn($r)=>$r['channel']===$channel));
            if(count($channelRows)!==count($snapshot))throw new \DomainException('contact_unavailable');
            foreach($channelRows as $r){
                $matching=array_values(array_filter($snapshot,fn($s)=>$s['contact_id']===$r['contactId']&&
                    $s['lookup_digest']===$this->changes->digest($channel,$r['value'])&&
                    (bool)$s['is_primary']===(bool)$r['isPrimary']&&(string)$s['verified_at']===(string)$r['verifiedAt']));
                if(count($matching)!==1)throw new \DomainException('contact_unavailable');
            }
            if($selected===null&&$snapshot!==[])throw new \DomainException('contact_unavailable');
            if($selected!==null){
                $match=array_values(array_filter($snapshot,fn($r)=>$r['contact_id']===$selected['contactId']&&
                    $r['lookup_digest']===$this->changes->digest($channel,$selected['value'])));
                if(count($match)!==1)throw new \DomainException('contact_unavailable');
            }
        }elseif($selected===null||$selected['verifiedAt']!==null)throw new \DomainException('contact_unavailable');
        if(!$this->limiter->consume('profile.verify.issue.subject',$subject,5,600)['allowed']||
           !$this->limiter->consume('profile.verify.issue.source',$source,10,600)['allowed'])throw new \DomainException('contact_rate_limited');
        $destination=$changing?$newContact:$selected['value'];
        if(!$this->limiter->consume('profile.verify.issue.destination',$channel.':'.$destination,3,600)['allowed'])throw new \DomainException('contact_rate_limited');
        $challenge=ProfileContactChallenge::issue($session,$subject,$channel,$destination);
        $session['profileContactChallenge']['contactId']=$selected['contactId']??null;
        $session['profileContactChallenge']['changing']=$changing;
        $session['profileContactChallenge']['snapshot']=$snapshot;
        $session['profileContactChallenge']['sessionBinding']=$sessionBinding;
        $result=['issued'=>true,'ttlSeconds'=>600];
        try{
            if($channel==='email'){
                if($this->deliver===null||!($this->deliver)($challenge['contact'],$challenge['proof']))throw new \DomainException('delivery_unavailable');
            }else{
                $binding=hash('sha256',implode("\0",[$sessionBinding,$subject,($selected['contactId']??'new'),bin2hex(random_bytes(32))]));
                $issued=$this->issuer?->issue($source,$binding,$challenge['contact'],'profile_change');
                if($issued===null)throw new \DomainException('contact_rate_limited');
                $session['profileContactChallenge']['telegramBinding']=$binding;
                $session['profileContactChallenge']['telegramChallenge']=$issued['challenge'];
                $result['url']=$issued['url'];
            }
            return $result;
        }catch(\Throwable $e){unset($session['profileContactChallenge']);throw $e;}
    }

    public function finish(array &$session,string $subject,string $sessionBinding,string $channel,string $proof,string $source):bool
    {
        $state=$session['profileContactChallenge']??null;
        if(!is_array($state)||($state['subject']??null)!==$subject||($state['sessionBinding']??null)!==$sessionBinding||
           ($state['channel']??null)!==$channel||($state['expiresAt']??0)<=time())return false;
        if(!$this->limiter->consume('profile.verify.finish.subject',$subject,30,600)['allowed']||
           !$this->limiter->consume('profile.verify.finish.source',$source,30,600)['allowed'])return false;
        if($channel==='email'){
            // Validate against a copy; clear the actual session only after the DB commits.
            $copy=$session;
            if(ProfileContactChallenge::consume($copy,$subject,$channel,$proof)!==$state['contact'])return false;
        }elseif($channel==='phone'){
            if($this->telegram===null||!$this->telegram->belongsTo($this->app,$this->pdo)||$this->telegramGuard===null||!$this->telegramGuard->allowFinish($source))return false;
        }else return false;
        $this->pdo->beginTransaction();
        try{
            if(($state['changing']??false)===true){
                if($this->changes===null||($channel==='phone'&&$this->telegram->consume($state['telegramChallenge'],$state['telegramBinding'],$state['contact'],'profile_change')===null)||
                   !$this->changes->apply($subject,$channel,$state['contact'],$state['contactId'],$state['snapshot'])){
                    $this->pdo->rollBack();return false;
                }
                $this->pdo->commit();
                unset($session['profileContactChallenge']);
                return true;
            }
            $q=$this->pdo->prepare('SELECT status FROM shared_auth_accounts WHERE application_id=? AND subject_id=? FOR UPDATE');
            $q->execute([$this->app,$subject]);
            if($q->fetchColumn()!=='active'){$this->pdo->rollBack();return false;}
            $digest=hash_hmac('sha256',$this->app."\0".$channel."\0".$state['contact'],$this->lookupKey);
            $q=$this->pdo->prepare('SELECT verified_at FROM shared_auth_contacts WHERE application_id=? AND subject_id=? AND contact_id=? AND channel=? AND lookup_digest=? FOR UPDATE');
            $params=[$this->app,$subject,$state['contactId'],$channel,$digest];
            $q->execute($params);$row=$q->fetch(\PDO::FETCH_ASSOC);
            if(!$row||$row['verified_at']!==null){$this->pdo->rollBack();return false;}
            if($channel==='phone'&&$this->telegram->consume($state['telegramChallenge'],$state['telegramBinding'],$state['contact'],'profile_change')===null){
                $this->pdo->rollBack();return false;
            }
            $q=$this->pdo->prepare('UPDATE shared_auth_contacts SET verified_at=UNIX_TIMESTAMP(),updated_at=UNIX_TIMESTAMP() WHERE application_id=? AND subject_id=? AND contact_id=? AND channel=? AND lookup_digest=? AND verified_at IS NULL');
            $q->execute($params);
            if($q->rowCount()!==1){$this->pdo->rollBack();return false;}
            $this->pdo->commit();
            unset($session['profileContactChallenge']);
            return true;
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
