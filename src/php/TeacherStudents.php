<?php
declare(strict_types=1);
namespace MyVocalDiary;

final class TeacherStudents
{
    public function __construct(private \PDO $pdo,private string $app,private string $teacher,private ?string $dataKey=null){}
    public function isTeacher():bool
    {
        $q=$this->pdo->prepare("SELECT 1 FROM mvd_registration_profiles WHERE application_id=? AND subject_id=? AND requested_role='teacher'");
        $q->execute([$this->app,$this->teacher]);
        return $q->fetchColumn()!==false;
    }
    public function list():array
    {
        $q=$this->pdo->prepare('SELECT student_id,first_name,last_name,active,phone,email,teacher_note,linked_subject_id,invitation_hash,invitation_expires_at,invited_subject_id FROM mvd_teacher_students WHERE application_id=? AND teacher_subject_id=? ORDER BY created_at,student_id');
        $q->execute([$this->app,$this->teacher]);
        return array_map(fn(array $r):array=>[
            'id'=>$r['student_id'],'firstName'=>$r['first_name'],'lastName'=>$r['last_name'],'active'=>(bool)$r['active'],
            'phone'=>$this->decrypt($r['phone']), 'email'=>$this->decrypt($r['email']), 'note'=>$this->decrypt($r['teacher_note']),
            'connected'=>$r['linked_subject_id']!==null,
            'invitationExpiresAt'=>$r['invitation_expires_at']===null?null:(int)$r['invitation_expires_at'],
            'invitationStatus'=>$r['linked_subject_id']!==null?'connected':(
                $r['invitation_expires_at']===null?'none':((int)$r['invitation_expires_at']===0?'revoked':(
                    (int)$r['invitation_expires_at']<=time()?'expired':($r['invited_subject_id']!==null?'targeted':'issued'))))
        ],$q->fetchAll(\PDO::FETCH_ASSOC));
    }
    private static function name(mixed $value):string
    {
        if(!is_string($value))throw new \InvalidArgumentException('Invalid name');
        $value=trim($value);
        if(!preg_match('/\A[\p{L}\p{M}][\p{L}\p{M} .\x{0027}\x{2019}-]{0,59}\z/uD',$value))throw new \InvalidArgumentException('Invalid name');
        return $value;
    }
    public function create(mixed $first,mixed $last):string
    {
        $first=self::name($first);$last=self::name($last);
        $id=bin2hex(random_bytes(16));
        $q=$this->pdo->prepare('INSERT INTO mvd_teacher_students (application_id,teacher_subject_id,student_id,first_name,last_name,created_at) VALUES (?,?,?,?,?,?)');
        $q->execute([$this->app,$this->teacher,$id,$first,$last,time()]);
        return $id;
    }
    private static function id(mixed $id):string
    {
        if(!is_string($id)||!preg_match('/\A[a-f0-9]{32}\z/D',$id))throw new \InvalidArgumentException('Invalid student ID');
        return $id;
    }
    private function key():string
    {
        if($this->dataKey===null||!preg_match('/\A[a-f0-9]{64}\z/iD',$this->dataKey))throw new \RuntimeException('Student card key unavailable');
        return hash_hmac('sha256','mvd-student-card-v1',hex2bin($this->dataKey),true);
    }
    private function encrypt(?string $value):?string
    {
        if($value===null)return null;
        $nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return $nonce.sodium_crypto_secretbox($value,$nonce,$this->key());
    }
    private function decrypt(?string $value):string
    {
        if($value===null)return '';
        $plain=sodium_crypto_secretbox_open(substr($value,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),substr($value,0,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),$this->key());
        if($plain===false)throw new \RuntimeException('Student card data unavailable');
        return $plain;
    }
    private static function field(mixed $v,int $limit):?string
    {
        if(!is_string($v)||!preg_match('//u',$v)||strlen($v)>4*$limit||
            preg_match_all('/./us',$v)>$limit)throw new \InvalidArgumentException('Invalid student data');
        $v=trim($v);
        return $v===''?null:$v;
    }
    public function update(mixed $id,mixed $first,mixed $last,mixed $phone,mixed $email,mixed $note):bool
    {
        $id=self::id($id);$first=self::name($first);$last=self::name($last);
        $phone=self::field($phone,32);$email=self::field($email,254);$note=self::field($note,2000);
        if($phone!==null&&!preg_match('/\A[+0-9 ()-]{5,32}\z/D',$phone))throw new \InvalidArgumentException('Invalid phone');
        if($email!==null&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new \InvalidArgumentException('Invalid email');
        $q=$this->pdo->prepare('UPDATE mvd_teacher_students SET first_name=?,last_name=?,phone=?,email=?,teacher_note=? WHERE application_id=? AND teacher_subject_id=? AND student_id=?');
        $q->execute([$first,$last,$this->encrypt($phone),$this->encrypt($email),$this->encrypt($note),$this->app,$this->teacher,$id]);
        $q=$this->pdo->prepare('SELECT 1 FROM mvd_teacher_students WHERE application_id=? AND teacher_subject_id=? AND student_id=?');
        $q->execute([$this->app,$this->teacher,$id]);return $q->fetchColumn()!==false;
    }
    public function setActive(mixed $id,bool $active):bool
    {
        if(!is_string($id)||!preg_match('/\A[a-f0-9]{32}\z/D',$id))throw new \InvalidArgumentException('Invalid student ID');
        $calendar=new TeacherCalendar($this->pdo,$this->app,$this->teacher);
        $this->pdo->beginTransaction();
        try{
            if(!$calendar->lockTeacher()){$this->pdo->rollBack();return false;}
            $q=$this->pdo->prepare('SELECT 1 FROM mvd_teacher_students WHERE application_id=? AND teacher_subject_id=? AND student_id=? FOR UPDATE');
            $q->execute([$this->app,$this->teacher,$id]);
            if($q->fetchColumn()===false){$this->pdo->rollBack();return false;}
            $q=$this->pdo->prepare('UPDATE mvd_teacher_students SET active=? WHERE application_id=? AND teacher_subject_id=? AND student_id=?');
            $q->execute([(int)$active,$this->app,$this->teacher,$id]);
            if(!$active){
                $q=$this->pdo->prepare('UPDATE mvd_teacher_students SET invitation_hash=NULL,invited_subject_id=NULL,invitation_expires_at=IF(invitation_expires_at IS NULL,NULL,0) WHERE application_id=? AND teacher_subject_id=? AND student_id=?');
                $q->execute([$this->app,$this->teacher,$id]);
                $calendar->cancelFutureForStudent($id);
            }
            $this->pdo->commit();
            return true;
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
