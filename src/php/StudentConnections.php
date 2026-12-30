<?php
declare(strict_types=1);
namespace MyVocalDiary;

/** Application-local invitations; actor always comes from an authenticated session. */
final class StudentConnections
{
    const TTL=604800;
    public function __construct(private \PDO $pdo,private string $app,private string $actor){}
    private function query(string $sql,array $values):\PDOStatement
    {
        $q=$this->pdo->prepare($sql);$q->execute($values);return $q;
    }
    private static function id(mixed $id):string
    {
        if(!is_string($id)||!preg_match('/\A[a-f0-9]{32}\z/D',$id))throw new \InvalidArgumentException('Invalid student ID');
        return $id;
    }
    private static function hashCode(mixed $code):string
    {
        if(!is_string($code)||!preg_match('/\A[a-f0-9]{24}\z/iD',trim($code)))throw new \InvalidArgumentException('Invalid invitation');
        return hash('sha256',strtolower(trim($code)));
    }
    private function card(mixed $id):array
    {
        $row=$this->query('SELECT * FROM mvd_teacher_students WHERE application_id=? AND teacher_subject_id=? AND student_id=? FOR UPDATE',[$this->app,$this->actor,self::id($id)])->fetch(\PDO::FETCH_ASSOC);
        if(!$row)throw new \DomainException('student_not_found');
        return $row;
    }
    private function transaction(callable $fn):mixed
    {
        $this->pdo->beginTransaction();
        try{$result=$fn();$this->pdo->commit();return $result;}
        catch(\Throwable $e){
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            if($e instanceof \PDOException && ($e->errorInfo[1]??null)===1062)throw new \DomainException('account_already_connected');
            throw $e;
        }
    }
    public function issue(mixed $id,mixed $target=null):array
    {
        return $this->transaction(function()use($id,$target){
            $card=$this->card($id);
            if(!$card['active']||$card['linked_subject_id']!==null)throw new \DomainException('invitation_unavailable');
            if($target!==null){
                if(!is_string($target)||!preg_match('/\A[\x21-\x7e]{1,256}\z/D',$target)||$target===$this->actor)
                    throw new \InvalidArgumentException('Invalid account ID');
                if(!$this->query('SELECT 1 FROM mvd_registration_profiles WHERE application_id=? AND subject_id=?',[$this->app,$target])->fetchColumn())
                    throw new \DomainException('invitation_unavailable');
                if($this->query('SELECT 1 FROM mvd_teacher_students WHERE application_id=? AND teacher_subject_id=? AND linked_subject_id=?',[$this->app,$this->actor,$target])->fetchColumn())
                    throw new \DomainException('account_already_connected');
            }
            $code=$target===null?bin2hex(random_bytes(12)):null;
            $expires=time()+self::TTL;
            $this->query('UPDATE mvd_teacher_students SET invitation_hash=?,invitation_expires_at=?,invited_subject_id=? WHERE application_id=? AND teacher_subject_id=? AND student_id=?',
                [$code===null?null:self::hashCode($code),$expires,$target,$this->app,$this->actor,$card['student_id']]);
            return ['code'=>$code,'expiresAt'=>$expires];
        });
    }
    public function revoke(mixed $id):void
    {
        $this->transaction(function()use($id){
            $card=$this->card($id);
            if($card['linked_subject_id']!==null)throw new \DomainException('invitation_unavailable');
            $this->query('UPDATE mvd_teacher_students SET invitation_hash=NULL,invitation_expires_at=0,invited_subject_id=NULL WHERE application_id=? AND teacher_subject_id=? AND student_id=?',
                [$this->app,$this->actor,$card['student_id']]);
        });
    }
    private function presentation(array $row):array
    {
        $names=new \SharedPlatform\Auth\DisplayNameService($this->pdo,$this->app);
        $profile=$names->get($row['teacher_subject_id']);
        return ['id'=>$row['student_id'],'teacherName'=>$profile['displayName']??'Педагог',
            'cardName'=>$row['first_name'].' '.$row['last_name'],'expiresAt'=>(int)$row['invitation_expires_at']];
    }
    private function eligible(array|false $row):array
    {
        if(!$row||!$row['active']||$row['linked_subject_id']!==null||
            (int)$row['invitation_expires_at']<=time()||$row['teacher_subject_id']===$this->actor)
            throw new \DomainException('invitation_unavailable');
        return $row;
    }
    private function locate(mixed $code,mixed $id,bool $lock=false):array
    {
        $sql='SELECT * FROM mvd_teacher_students WHERE application_id=? AND ';
        $args=[$this->app];
        if($code!==null){$sql.='invitation_hash=? AND invited_subject_id IS NULL';$args[]=self::hashCode($code);}
        else{$sql.='student_id=? AND invited_subject_id=?';$args[]=self::id($id);$args[]=$this->actor;}
        return $this->eligible($this->query($sql.($lock?' FOR UPDATE':''),$args)->fetch(\PDO::FETCH_ASSOC));
    }
    public function preview(mixed $code):array
    {
        return $this->presentation($this->locate($code,null));
    }
    public function connections():array
    {
        $rows=$this->query('SELECT * FROM mvd_teacher_students WHERE application_id=? AND (linked_subject_id=? OR (invited_subject_id=? AND active=1 AND invitation_expires_at>? AND linked_subject_id IS NULL)) ORDER BY created_at',
            [$this->app,$this->actor,$this->actor,time()])->fetchAll(\PDO::FETCH_ASSOC);
        return ['accountId'=>$this->actor,'connections'=>array_map(fn($r)=>$this->presentation($r)+[
            'status'=>$r['linked_subject_id']===null?'pending':($r['active']?'connected':'disabled')],$rows)];
    }
    /** Read only lessons of active cards linked to this subject, never a teacher's full calendar. */
    public function lessons(mixed $from):array
    {
        if(!is_string($from)||!preg_match('/\A20[0-9]{2}-[0-9]{2}-[0-9]{2}\z/D',$from))
            throw new \InvalidArgumentException('Invalid lesson date');
        $start=\DateTimeImmutable::createFromFormat('!Y-m-d',$from,new \DateTimeZone('Europe/Moscow'));
        if(!$start||$start->format('Y-m-d')!==$from)throw new \InvalidArgumentException('Invalid lesson date');
        $sql='SELECT l.lesson_id,l.student_id,l.teacher_subject_id,l.starts_at,l.ends_at,l.status FROM mvd_teacher_lessons l
            JOIN mvd_teacher_students s ON s.application_id=l.application_id AND s.teacher_subject_id=l.teacher_subject_id AND s.student_id=l.student_id
            WHERE l.application_id=? AND s.linked_subject_id=? AND s.active=1';
        $names=new \SharedPlatform\Auth\DisplayNameService($this->pdo,$this->app);
        $cache=[];
        $present=function(array $r)use($names,&$cache):array{
            $teacher=$r['teacher_subject_id'];
            $cache[$teacher]??=$names->get($teacher)['displayName']??'Педагог';
            return ['id'=>$r['lesson_id'],'connectionId'=>$r['student_id'],'teacherName'=>$cache[$teacher],
                'date'=>substr($r['starts_at'],0,10),'time'=>substr($r['starts_at'],11,5),'endTime'=>substr($r['ends_at'],11,5),
                'duration'=>(int)((strtotime($r['ends_at'].' UTC')-strtotime($r['starts_at'].' UTC'))/60),'status'=>$r['status']];
        };
        $week=$this->query($sql.' AND l.starts_at>=? AND l.starts_at<? ORDER BY l.starts_at,l.lesson_id',
            [$this->app,$this->actor,$start->format('Y-m-d H:i:s'),$start->modify('+7 days')->format('Y-m-d H:i:s')])->fetchAll(\PDO::FETCH_ASSOC);
        $upcoming=$this->query($sql." AND l.status='scheduled' AND l.starts_at>=? ORDER BY l.starts_at,l.lesson_id LIMIT 10",
            [$this->app,$this->actor,TeacherCalendar::now()->format('Y-m-d H:i:s')])->fetchAll(\PDO::FETCH_ASSOC);
        $pending=$this->query($sql." AND l.status='pending' ORDER BY l.starts_at,l.lesson_id",[$this->app,$this->actor])->fetchAll(\PDO::FETCH_ASSOC);
        return ['requests'=>array_map($present,$pending),'lessons'=>array_map($present,$week),'upcoming'=>array_map($present,$upcoming),'today'=>TeacherCalendar::now()->format('Y-m-d')];
    }
    public function accept(mixed $code,mixed $id):void
    {
        $this->transaction(function()use($code,$id){
            $row=$this->locate($code,$id,true);
            $this->query('UPDATE mvd_teacher_students SET linked_subject_id=?,invitation_hash=NULL,invited_subject_id=NULL,invitation_expires_at=NULL WHERE application_id=? AND teacher_subject_id=? AND student_id=?',
                [$this->actor,$this->app,$row['teacher_subject_id'],$row['student_id']]);
        });
    }
}
