<?php
declare(strict_types=1);
namespace MyVocalDiary;

final class TeacherStudents
{
    public function __construct(private \PDO $pdo,private string $app,private string $teacher){}
    public function isTeacher():bool
    {
        $q=$this->pdo->prepare("SELECT 1 FROM mvd_registration_profiles WHERE application_id=? AND subject_id=? AND requested_role='teacher'");
        $q->execute([$this->app,$this->teacher]);
        return $q->fetchColumn()!==false;
    }
    public function list():array
    {
        $q=$this->pdo->prepare('SELECT student_id,first_name,last_name,active FROM mvd_teacher_students WHERE application_id=? AND teacher_subject_id=? ORDER BY created_at,student_id');
        $q->execute([$this->app,$this->teacher]);
        return array_map(static fn(array $r):array=>[
            'id'=>$r['student_id'],'firstName'=>$r['first_name'],'lastName'=>$r['last_name'],'active'=>(bool)$r['active']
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
            if(!$active)$calendar->cancelFutureForStudent($id);
            $this->pdo->commit();
            return true;
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
