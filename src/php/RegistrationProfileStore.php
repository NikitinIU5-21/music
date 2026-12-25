<?php
declare(strict_types=1);
namespace MyVocalDiary;

final class RegistrationProfileStore
{
    public function __construct(private \PDO $pdo,private string $applicationId){}
    /** Trusted caller supplies server-validated consent records inside the Auth Core transaction. Caller owns commit and rollback. */
    public function save(string $subjectId,string $role,array $accepted):void
    {
        if(!in_array($role,['teacher','student','both'],true)||!$this->pdo->inTransaction())
            throw new \InvalidArgumentException('Invalid registration profile');
        foreach(['terms','personal_data_consent'] as $type){
            if(!isset($accepted[$type]['version'],$accepted[$type]['digest']))
                throw new \InvalidArgumentException('Missing legal acceptance');
        }
            $s=$this->pdo->prepare('SELECT status FROM shared_auth_accounts WHERE application_id=? AND subject_id=? FOR UPDATE');
            $s->execute([$this->applicationId,$subjectId]);
            if($s->fetchColumn()!=='pending')throw new \RuntimeException('Expected pending account');
            $s=$this->pdo->prepare('INSERT INTO mvd_registration_profiles(application_id,subject_id,requested_role,created_at) VALUES(?,?,?,UNIX_TIMESTAMP())');
            $s->execute([$this->applicationId,$subjectId,$role]);
            $s=$this->pdo->prepare('INSERT INTO mvd_registration_consents(application_id,subject_id,document_type,document_version,document_digest,accepted_at) VALUES(?,?,?,?,?,UNIX_TIMESTAMP())');
            foreach(['terms','personal_data_consent'] as $type){
                $s->execute([$this->applicationId,$subjectId,$type,$accepted[$type]['version'],$accepted[$type]['digest']]);
            }
    }
}
