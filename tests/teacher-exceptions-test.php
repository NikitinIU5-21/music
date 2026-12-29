<?php
declare(strict_types=1);
require __DIR__.'/../src/php/TeacherCalendar.php';
use MyVocalDiary\TeacherCalendar as C;
function check(bool $ok):void{if(!$ok)throw new RuntimeException('Exception test failed');}
$r=['start'=>'10:00','end'=>'12:00','type'=>'available'];
$s=['days'=>array_fill(0,7,[$r])];
$x=C::validateExceptions([['date'=>'2027-01-02','ranges'=>[$r]],['date'=>'2027-01-01','ranges'=>[]]]);
check(C::validateExceptions($x)===$x);
check(C::effectiveRanges($s,$x,'2027-01-01')===[]);
check(C::effectiveRanges($s,$x,'2027-01-03')===[$r]);
check(C::isExcluded($x,'2027-01-01','10:00','11:00'));
check(!C::isExcluded($x,'2027-01-02','10:00','11:00'));
check(C::isExcluded($x,'2027-01-02','11:30','12:30'));
foreach([[['date'=>'2027-02-30']],[$x[0],$x[0]],[['date'=>'2027-01-02','ranges'=>[$r,$r]]]] as $bad){
 try{C::validateExceptions($bad);throw new RuntimeException('Invalid exception accepted');}catch(InvalidArgumentException){}
}
echo "Teacher exceptions OK\n";
