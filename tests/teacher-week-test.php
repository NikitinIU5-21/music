<?php
declare(strict_types=1);
require __DIR__.'/../src/php/TeacherCalendar.php';
use MyVocalDiary\TeacherCalendar;
$days=array_fill(0,7,[]);
$days[0]=[['start'=>'14:00','end'=>'20:00','type'=>'available'],['start'=>'13:00','end'=>'14:00','type'=>'unavailable']];
$input=['days'=>$days,'duration'=>60,'horizon'=>30];
$result=TeacherCalendar::validateSchedule($input);
if($result['days'][0][0]['start']!=='13:00')throw new RuntimeException('Sorting failed');
if(TeacherCalendar::validateSchedule($result)!==$result)throw new RuntimeException('Normalization is not idempotent');
foreach([array_replace($input,['duration'=>15]),array_replace($input,['horizon'=>1]),array_replace($input,['days'=>[]]),array_replace($input,['days'=>array_replace($days,[0=>[['start'=>'10:00','end'=>'12:00','type'=>'available'],['start'=>'11:00','end'=>'13:00','type'=>'unavailable']]])])] as $bad){
    try{TeacherCalendar::validateSchedule($bad);throw new RuntimeException('Invalid schedule accepted');}catch(InvalidArgumentException){}
}
echo "TEACHER_WEEK_TEST_OK\n";
