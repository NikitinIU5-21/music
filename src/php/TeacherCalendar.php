<?php
declare(strict_types=1);
namespace MyVocalDiary;

final class TeacherCalendar
{
    public function __construct(private \PDO $pdo,private string $app,private string $teacher){}
    // Calendar wall time is Moscow time until teacher time-zone preferences are introduced.
    public static function now():\DateTimeImmutable
    {
        return new \DateTimeImmutable('now',new \DateTimeZone('Europe/Moscow'));
    }
    private static function date(mixed $value):\DateTimeImmutable
    {
        if(!is_string($value)||!preg_match('/\A20[0-9]{2}-[0-9]{2}-[0-9]{2}\z/D',$value))throw new \InvalidArgumentException('Invalid lesson date');
        $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$value,new \DateTimeZone('Europe/Moscow'));
        if(!$d||$d->format('Y-m-d')!==$value)throw new \InvalidArgumentException('Invalid lesson date');
        return $d;
    }
    public function lockTeacher():bool
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Calendar lock requires transaction');
        $q=$this->pdo->prepare("SELECT 1 FROM mvd_registration_profiles WHERE application_id=? AND subject_id=? AND requested_role='teacher' FOR UPDATE");
        $q->execute([$this->app,$this->teacher]);
        return $q->fetchColumn()!==false;
    }
    public function list(mixed $from):array
    {
        $start=self::date($from);$end=$start->modify('+7 days');
        $q=$this->pdo->prepare('SELECT l.lesson_id,l.student_id,l.starts_at,l.ends_at,l.status,s.first_name,s.last_name FROM mvd_teacher_lessons l JOIN mvd_teacher_students s ON s.application_id=l.application_id AND s.teacher_subject_id=l.teacher_subject_id AND s.student_id=l.student_id WHERE l.application_id=? AND l.teacher_subject_id=? AND l.starts_at>=? AND l.starts_at<? ORDER BY l.starts_at,l.lesson_id');
        $q->execute([$this->app,$this->teacher,$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s')]);
        $lessons=array_map(static fn(array $r):array=>[
            'id'=>$r['lesson_id'],'studentId'=>$r['student_id'],'studentName'=>$r['first_name'].' '.$r['last_name'],
            'date'=>substr($r['starts_at'],0,10),'time'=>substr($r['starts_at'],11,5),'endTime'=>substr($r['ends_at'],11,5),
            'duration'=>(int)((strtotime($r['ends_at'].' UTC')-strtotime($r['starts_at'].' UTC'))/60),'status'=>$r['status']
        ],$q->fetchAll(\PDO::FETCH_ASSOC));
        $now=self::now();$today=$now->setTime(0,0);$week=$today->modify('monday this week');
        $q=$this->pdo->prepare("SELECT COUNT(*) FROM mvd_teacher_lessons WHERE application_id=? AND teacher_subject_id=? AND status='scheduled' AND starts_at>=? AND starts_at<?");
        $count=function(\DateTimeImmutable $a,\DateTimeImmutable $b)use($q):int{
            $q->execute([$this->app,$this->teacher,$a->format('Y-m-d H:i:s'),$b->format('Y-m-d H:i:s')]);return (int)$q->fetchColumn();
        };
        return ['lessons'=>$lessons,'today'=>$today->format('Y-m-d'),'todayCount'=>$count($today,$today->modify('+1 day')),'weekCount'=>$count($week,$week->modify('+7 days'))];
    }
    // A row lock on the same teacher serializes all schedule creation and disabling.
    // Intervals are half-open: adjacent lessons are allowed; overlap is not.
    public function create(mixed $student,mixed $date,mixed $time,mixed $duration):string
    {
        if(!is_string($student)||!preg_match('/\A[a-f0-9]{32}\z/D',$student)||
           !is_string($time)||!preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/D',$time)||
           !in_array($duration,[45,60,90],true))throw new \InvalidArgumentException('Invalid lesson');
        $day=self::date($date);[$h,$m]=array_map('intval',explode(':',$time));
        $start=$day->setTime($h,$m);$end=$start->modify('+'.$duration.' minutes');
        if($end>$day->modify('+1 day'))throw new \InvalidArgumentException('Invalid lesson');
        $a=$start->format('Y-m-d H:i:s');$b=$end->format('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try{
            if(!$this->lockTeacher())throw new \DomainException('teacher_required');
            $q=$this->pdo->prepare('SELECT active FROM mvd_teacher_students WHERE application_id=? AND teacher_subject_id=? AND student_id=? FOR UPDATE');
            $q->execute([$this->app,$this->teacher,$student]);
            if((int)$q->fetchColumn()!==1)throw new \DomainException('student_not_found');
            $q=$this->pdo->prepare("SELECT 1 FROM mvd_teacher_lessons WHERE application_id=? AND teacher_subject_id=? AND status='scheduled' AND starts_at<? AND ends_at>? LIMIT 1 FOR UPDATE");
            $q->execute([$this->app,$this->teacher,$b,$a]);
            if($q->fetchColumn()!==false)throw new \DomainException('lesson_overlap');
            $id=bin2hex(random_bytes(16));
            $q=$this->pdo->prepare('INSERT INTO mvd_teacher_lessons (application_id,teacher_subject_id,lesson_id,student_id,starts_at,ends_at,created_at) VALUES (?,?,?,?,?,?,?)');
            $q->execute([$this->app,$this->teacher,$id,$student,$a,$b,time()]);
            $this->pdo->commit();
            return $id;
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
    public function cancelFutureForStudent(string $student):void
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Calendar lock requires transaction');
        $q=$this->pdo->prepare("UPDATE mvd_teacher_lessons SET status='cancelled' WHERE application_id=? AND teacher_subject_id=? AND student_id=? AND status='scheduled' AND starts_at>?");
        $q->execute([$this->app,$this->teacher,$student,self::now()->format('Y-m-d H:i:s')]);
    }
}
