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
    public function pendingRequests():array
    {
        $q=$this->pdo->prepare("SELECT l.lesson_id,l.student_id,l.starts_at,l.ends_at,s.first_name,s.last_name FROM mvd_teacher_lessons l JOIN mvd_teacher_students s ON s.application_id=l.application_id AND s.teacher_subject_id=l.teacher_subject_id AND s.student_id=l.student_id WHERE l.application_id=? AND l.teacher_subject_id=? AND l.status='pending' ORDER BY l.starts_at,l.lesson_id");
        $q->execute([$this->app,$this->teacher]);
        return array_map(static fn($r)=>['id'=>$r['lesson_id'],'studentId'=>$r['student_id'],'studentName'=>$r['first_name'].' '.$r['last_name'],'date'=>substr($r['starts_at'],0,10),'time'=>substr($r['starts_at'],11,5),'duration'=>(int)((strtotime($r['ends_at'].' UTC')-strtotime($r['starts_at'].' UTC'))/60),'status'=>'pending'],$q->fetchAll(\PDO::FETCH_ASSOC));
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
        return ['requests'=>$this->pendingRequests(),'lessons'=>$lessons,'today'=>$today->format('Y-m-d'),'todayCount'=>$count($today,$today->modify('+1 day')),'weekCount'=>$count($week,$week->modify('+7 days'))];
    }
    // The teacher row serializes all schedule mutations and disabling a student.
    private static function interval(mixed $date,mixed $time,mixed $duration):array
    {
        if(!is_string($time)||!preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/D',$time)||
           !in_array($duration,[45,60,90],true))throw new \InvalidArgumentException('Invalid lesson');
        $day=self::date($date);[$h,$m]=array_map('intval',explode(':',$time));
        $start=$day->setTime($h,$m);$end=$start->modify('+'.$duration.' minutes');
        if($end>$day->modify('+1 day'))throw new \InvalidArgumentException('Invalid lesson');
        return [$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s')];
    }
    private static function validateId(mixed $id):void
    {
        if(!is_string($id)||!preg_match('/\A[a-f0-9]{32}\z/D',$id))throw new \InvalidArgumentException('Invalid lesson');
    }
    private function requireStudent(string $student):void
    {
        $q=$this->pdo->prepare('SELECT active FROM mvd_teacher_students WHERE application_id=? AND teacher_subject_id=? AND student_id=? FOR UPDATE');
        $q->execute([$this->app,$this->teacher,$student]);
        if((int)$q->fetchColumn()!==1)throw new \DomainException('student_not_found');
    }
    private function requireFree(string $a,string $b,?string $exclude=null):void
    {
        $sql="SELECT 1 FROM mvd_teacher_lessons WHERE application_id=? AND teacher_subject_id=? AND status IN ('scheduled','pending') AND starts_at<? AND ends_at>?";
        $params=[$this->app,$this->teacher,$b,$a];
        if($exclude!==null){$sql.=' AND lesson_id<>?';$params[]=$exclude;}
        $q=$this->pdo->prepare($sql.' LIMIT 1 FOR UPDATE');$q->execute($params);
        if($q->fetchColumn()!==false)throw new \DomainException('lesson_overlap');
    }
    private function mutate(callable $fn):mixed
    {
        $this->pdo->beginTransaction();
        try{
            if(!$this->lockTeacher())throw new \DomainException('teacher_required');
            $result=$fn();$this->pdo->commit();return $result;
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
    public function create(mixed $student,mixed $date,mixed $time,mixed $duration):string
    {
        self::validateId($student);[$a,$b]=self::interval($date,$time,$duration);
        return $this->mutate(function()use($student,$a,$b):string{
            $this->requireStudent($student);$this->requireFree($a,$b);
            $id=bin2hex(random_bytes(16));
            $q=$this->pdo->prepare('INSERT INTO mvd_teacher_lessons (application_id,teacher_subject_id,lesson_id,student_id,starts_at,ends_at,created_at) VALUES (?,?,?,?,?,?,?)');
            $q->execute([$this->app,$this->teacher,$id,$student,$a,$b,time()]);
            return $id;
        });
    }
    private function scheduledLesson(string $id):array
    {
        $q=$this->pdo->prepare('SELECT student_id,status FROM mvd_teacher_lessons WHERE application_id=? AND teacher_subject_id=? AND lesson_id=? FOR UPDATE');
        $q->execute([$this->app,$this->teacher,$id]);$row=$q->fetch(\PDO::FETCH_ASSOC);
        if(!$row)throw new \DomainException('lesson_not_found');
        if($row['status']!=='scheduled')throw new \DomainException('lesson_not_scheduled');
        return $row;
    }
    public function move(mixed $id,mixed $date,mixed $time,mixed $duration):void
    {
        self::validateId($id);[$a,$b]=self::interval($date,$time,$duration);
        $this->mutate(function()use($id,$a,$b):void{
            $row=$this->scheduledLesson($id);$this->requireStudent($row['student_id']);$this->requireFree($a,$b,$id);
            $q=$this->pdo->prepare('UPDATE mvd_teacher_lessons SET starts_at=?,ends_at=? WHERE application_id=? AND teacher_subject_id=? AND lesson_id=?');
            $q->execute([$a,$b,$this->app,$this->teacher,$id]);
        });
    }
    public function cancel(mixed $id):void
    {
        self::validateId($id);
        $this->mutate(function()use($id):void{
            $this->scheduledLesson($id);
            $q=$this->pdo->prepare("UPDATE mvd_teacher_lessons SET status='cancelled' WHERE application_id=? AND teacher_subject_id=? AND lesson_id=?");
            $q->execute([$this->app,$this->teacher,$id]);
        });
    }
    public function cancelFutureForStudent(string $student):void
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Calendar lock requires transaction');
        $q=$this->pdo->prepare("UPDATE mvd_teacher_lessons SET status='cancelled' WHERE application_id=? AND teacher_subject_id=? AND student_id=? AND status IN ('scheduled','pending') AND starts_at>?");
        $q->execute([$this->app,$this->teacher,$student,self::now()->format('Y-m-d H:i:s')]);
    }

    public static function validateWeek(mixed $week):array
    {
        if(!is_array($week)||!array_is_list($week)||count($week)!==7)throw new \InvalidArgumentException('Invalid week');
        foreach($week as &$day){
            if(!is_array($day)||!array_is_list($day)||count($day)>48)throw new \InvalidArgumentException('Invalid day');
            foreach($day as $range){
                if(!is_array($range)||!in_array($range['type']??null,['available','unavailable'],true))throw new \InvalidArgumentException('Invalid range');
                foreach(['start','end'] as $key){
                    if(!is_string($range[$key]??null)||!preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/D',$range[$key]))throw new \InvalidArgumentException('Invalid time');
                }
                if($range['start'] >= $range['end'])throw new \InvalidArgumentException('Invalid interval');
            }
            usort($day,static fn($a,$b)=>strcmp($a['start'],$b['start']));
            $end='00:00';
            foreach($day as $range){
                if($range['start']<$end)throw new \InvalidArgumentException('Overlapping intervals');
                $end=$range['end'];
            }
            $day=array_map(static fn($r)=>['start'=>$r['start'],'end'=>$r['end'],'type'=>$r['type']],$day);
        }
        unset($day);
        return $week;
    }
    public static function validateSchedule(mixed $value):array
    {
        if(!is_array($value)||!in_array($value['duration']??null,[45,60,90],true)||!in_array($value['horizon']??null,[7,14,30,60,90],true))throw new \InvalidArgumentException('Invalid schedule settings');
        return ['days'=>self::validateWeek($value['days']??null),'duration'=>$value['duration'],'horizon'=>$value['horizon']];
    }
    public function typicalWeek():array
    {
        $q=$this->pdo->prepare("SELECT typical_week FROM mvd_registration_profiles WHERE application_id=? AND subject_id=? AND requested_role='teacher'");
        $q->execute([$this->app,$this->teacher]);
        $value=$q->fetchColumn();
        if($value===false)throw new \DomainException('teacher_required');
        return $value===null?['days'=>array_fill(0,7,[]),'duration'=>60,'horizon'=>30]:self::validateSchedule(json_decode($value,true,512,JSON_THROW_ON_ERROR));
    }
    public function saveTypicalWeek(mixed $week):array
    {
        $week=self::validateSchedule($week);
        return $this->mutate(function()use($week):array{
            $q=$this->pdo->prepare("UPDATE mvd_registration_profiles SET typical_week=? WHERE application_id=? AND subject_id=? AND requested_role='teacher'");
            $q->execute([json_encode($week,JSON_THROW_ON_ERROR),$this->app,$this->teacher]);
            return $week;
        });
    }

    public static function validateExceptions(mixed $items):array
    {
        if(!is_array($items)||!array_is_list($items)||count($items)>100)throw new \InvalidArgumentException('Invalid exceptions');
        $out=[];$seen=[];
        foreach($items as $item){
            if(!is_array($item))throw new \InvalidArgumentException('Invalid exception');
            $date=self::date($item['date']??null)->format('Y-m-d');
            if(isset($seen[$date]))throw new \InvalidArgumentException('Duplicate date');
            $seen[$date]=true;
            $ranges=$item['ranges']??[];
            $ranges=self::validateWeek([$ranges,[],[],[],[],[],[]])[0];
            $out[]=['date'=>$date,'ranges'=>$ranges];
        }
        usort($out,static fn($a,$b)=>strcmp($a['date'],$b['date']));
        return $out;
    }
    public static function effectiveRanges(array $schedule,array $items,string $date):array
    {
        $day=(int)self::date($date)->format('N')-1;
        foreach($items as $item)if($item['date']===$date)return $item['ranges'];
        return $schedule['days'][$day];
    }
    public static function isExcluded(array $items,string $date,string $start,string $end):bool
    {
        foreach($items as $item){
            if($item['date']!==$date)continue;
            foreach($item['ranges'] as $range){
                if($range['type']==='available'&&$range['start']<=$start&&$range['end']>=$end)return false;
            }
            return true;
        }
        return false;
    }
    public function exceptions():array
    {
        $q=$this->pdo->prepare("SELECT calendar_exceptions FROM mvd_registration_profiles WHERE application_id=? AND subject_id=? AND requested_role='teacher'");
        $q->execute([$this->app,$this->teacher]);
        $v=$q->fetchColumn();
        if($v===false)throw new \DomainException('teacher_required');
        return $v===null?[]:self::validateExceptions(json_decode($v,true,512,JSON_THROW_ON_ERROR));
    }
    /** Generate only future slots wholly inside the effective availability window. */
    public function availableSlots(mixed $from,?string $exclude=null):array
    {
        $day=self::date($from);$now=self::now();$schedule=$this->typicalWeek();$exceptions=$this->exceptions();
        $limit=$now->setTime(0,0)->modify('+'.$schedule['horizon'].' days');
        $q=$this->pdo->prepare("SELECT lesson_id,starts_at,ends_at FROM mvd_teacher_lessons WHERE application_id=? AND teacher_subject_id=? AND status IN ('scheduled','pending') AND starts_at<? AND ends_at>?");
        $q->execute([$this->app,$this->teacher,$day->modify('+7 days')->format('Y-m-d H:i:s'),$day->format('Y-m-d H:i:s')]);
        $busy=$q->fetchAll(\PDO::FETCH_ASSOC);$slots=[];
        for($i=0;$i<7;$i++){
            $date=$day->modify('+'.$i.' days');
            if($date>=$limit)break;
            foreach(self::effectiveRanges($schedule,$exceptions,$date->format('Y-m-d')) as $range){
                if($range['type']!=='available')continue;
                $a=new \DateTimeImmutable($date->format('Y-m-d').' '.$range['start'],new \DateTimeZone('Europe/Moscow'));
                $end=new \DateTimeImmutable($date->format('Y-m-d').' '.$range['end'],new \DateTimeZone('Europe/Moscow'));
                for(;$a<$end;$a=$b){
                    $b=$a->modify('+'.$schedule['duration'].' minutes');
                    if($b>$end)break;
                    if($a<=$now)continue;
                    $start=$a->format('Y-m-d H:i:s');$finish=$b->format('Y-m-d H:i:s');
                    foreach($busy as $lesson)if($lesson['lesson_id']!==$exclude&&$lesson['starts_at']<$finish&&$lesson['ends_at']>$start)continue 2;
                    $slots[]=['date'=>$a->format('Y-m-d'),'time'=>$a->format('H:i'),'duration'=>$schedule['duration']];
                }
            }
        }
        return $slots;
    }

    /** Validate a requested slot against the current schedule under the teacher lock. */
    public function requireAvailableSlot(mixed $date,mixed $time,mixed $duration,?string $exclude=null):void
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Calendar lock requires transaction');
        [$a,$b]=self::interval($date,$time,$duration);
        foreach($this->availableSlots($date,$exclude) as $slot){
            if($slot['date']===$date&&$slot['time']===$time&&$slot['duration']===$duration){
                $this->requireFree($a,$b,$exclude);
                return;
            }
        }
        throw new \DomainException('slot_unavailable');
    }

    public function requestSlot(string $actor,mixed $student,mixed $date,mixed $time,mixed $duration):string
    {
        self::validateId($student);[$a,$b]=self::interval($date,$time,$duration);
        return $this->mutate(function()use($actor,$student,$date,$time,$duration,$a,$b):string{
            $q=$this->pdo->prepare('SELECT linked_subject_id FROM mvd_teacher_students WHERE application_id=? AND teacher_subject_id=? AND student_id=? AND active=1 FOR UPDATE');
            $q->execute([$this->app,$this->teacher,$student]);
            if($q->fetchColumn()!==$actor)throw new \DomainException('student_not_found');
            $this->requireAvailableSlot($date,$time,$duration);
            $id=bin2hex(random_bytes(16));
            $q=$this->pdo->prepare("INSERT INTO mvd_teacher_lessons (application_id,teacher_subject_id,lesson_id,student_id,starts_at,ends_at,created_at,status) VALUES (?,?,?,?,?,?,?,'pending')");
            $q->execute([$this->app,$this->teacher,$id,$student,$a,$b,time()]);
            return $id;
        });
    }
    public function decideRequest(mixed $id,bool $accept):void
    {
        self::validateId($id);
        $this->mutate(function()use($id,$accept):void{
            $q=$this->pdo->prepare("SELECT student_id,starts_at,ends_at FROM mvd_teacher_lessons WHERE application_id=? AND teacher_subject_id=? AND lesson_id=? AND status='pending' FOR UPDATE");
            $q->execute([$this->app,$this->teacher,$id]);$row=$q->fetch(\PDO::FETCH_ASSOC);
            if(!$row)throw new \DomainException('lesson_not_found');
            if($accept){
                $this->requireStudent($row['student_id']);
                if($row['starts_at']<=self::now()->format('Y-m-d H:i:s'))throw new \DomainException('slot_unavailable');
                $duration=(int)((strtotime($row['ends_at'].' UTC')-strtotime($row['starts_at'].' UTC'))/60);
                $this->requireAvailableSlot(substr($row['starts_at'],0,10),substr($row['starts_at'],11,5),$duration,$id);
            }
            $q=$this->pdo->prepare("UPDATE mvd_teacher_lessons SET status=? WHERE application_id=? AND teacher_subject_id=? AND lesson_id=?");
            $q->execute([$accept?'scheduled':'cancelled',$this->app,$this->teacher,$id]);
        });
    }

    public function saveExceptions(mixed $items):array
    {
        $items=self::validateExceptions($items);
        return $this->mutate(function()use($items):array{
            $q=$this->pdo->prepare("UPDATE mvd_registration_profiles SET calendar_exceptions=? WHERE application_id=? AND subject_id=? AND requested_role='teacher'");
            $q->execute([json_encode($items,JSON_THROW_ON_ERROR),$this->app,$this->teacher]);
            return $items;
        });
    }
}
