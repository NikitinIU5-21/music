<?php
declare(strict_types=1);
namespace MyVocalDiary;

use SharedPlatform\Security\Envelope;

/** Product-local write boundary. Caller consumes ownership proof in the SAME transaction. */
final class ProfileContactChange
{
    public function __construct(private \PDO $pdo,private string $app,private string $keyId,
        private string $encryptionKey,private string $lookupKey){}

    public function digest(string $channel,string $contact):string
    {
        return hash_hmac('sha256',$this->app."\0".$channel."\0".$contact,$this->lookupKey);
    }

    /** Snapshot every existing row in this channel, to reject a stale replacement. */
    public function snapshot(string $subject,string $channel,bool $lock=false):array
    {
        if($lock&&!$this->pdo->inTransaction())throw new \LogicException('Transaction required');
        $q=$this->pdo->prepare('SELECT contact_id,lookup_digest,is_primary,verified_at FROM shared_auth_contacts WHERE application_id=? AND subject_id=? AND channel=? ORDER BY contact_id'.($lock?' FOR UPDATE':''));
        $q->execute([$this->app,$subject,$channel]);
        return $q->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function apply(string $subject,string $channel,string $contact,?string $replaceId,array $expected):bool
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Transaction required');
        if(!in_array($channel,['email','phone'],true))return false;
        // Never introduce new lookup rows while a dual-index campaign is active.
        $q=$this->pdo->prepare('SELECT active_index,consolidation_state,target_tag FROM shared_auth_contact_lookup_campaigns WHERE application_id=? FOR SHARE');
        $q->execute([$this->app]);$campaign=$q->fetch(\PDO::FETCH_ASSOC);
        $tag=hash_hmac('sha256',"contact-lookup-staging-v1\0".$this->app,$this->lookupKey);
        if($campaign&&($campaign['consolidation_state']!=='done'||!hash_equals($campaign['target_tag'],$tag)))return false;
        $q=$this->pdo->prepare('SELECT status FROM shared_auth_accounts WHERE application_id=? AND subject_id=? FOR UPDATE');
        $q->execute([$this->app,$subject]);
        if($q->fetchColumn()!=='active')return false;
        $current=$this->snapshot($subject,$channel,true);
        if($current!==$expected||($replaceId===null&&$current!==[])||
           ($replaceId!==null&&!in_array($replaceId,array_column($current,'contact_id'),true)))return false;
        $digest=$this->digest($channel,$contact);
        $q=$this->pdo->prepare('SELECT contact_id FROM shared_auth_contacts WHERE application_id=? AND channel=? AND lookup_digest=? FOR UPDATE');
        $q->execute([$this->app,$channel,$digest]);
        if($q->fetchColumn()!==false)return false;
        $id=bin2hex(random_bytes(16));
        $envelope=Envelope::encrypt(json_encode(['value'=>$contact],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
            $this->encryptionKey,$this->keyId,['applicationId'=>$this->app,'ownerId'=>$subject,'objectId'=>$id]);
        $now=time();
        // Insert verified new row, then retire only the displayed old row.
        $q=$this->pdo->prepare('INSERT INTO shared_auth_contacts(application_id,contact_id,subject_id,channel,lookup_digest,contact_envelope,is_primary,verified_at,created_at,updated_at) VALUES(?,?,?,?,?,?,1,?,?,?)');
        try{$q->execute([$this->app,$id,$subject,$channel,$digest,json_encode($envelope,JSON_THROW_ON_ERROR),$now,$now,$now]);}
        catch(\PDOException $e){if(($e->errorInfo[1]??null)===1062)return false;throw $e;}
        $q=$this->pdo->prepare('UPDATE shared_auth_contacts SET is_primary=0,updated_at=? WHERE application_id=? AND subject_id=? AND channel=? AND contact_id<>? AND is_primary=1');
        $q->execute([$now,$this->app,$subject,$channel,$id]);
        if($replaceId!==null){
            $q=$this->pdo->prepare('DELETE FROM shared_auth_contacts WHERE application_id=? AND subject_id=? AND channel=? AND contact_id=?');
            $q->execute([$this->app,$subject,$channel,$replaceId]);
            if($q->rowCount()!==1)return false;
        }
        // Old recovery credentials must not survive a change in contact ownership.
        $q=$this->pdo->prepare('DELETE FROM shared_auth_password_resets WHERE application_id=? AND subject_id=?');
        $q->execute([$this->app,$subject]);
        return true;
    }
}
