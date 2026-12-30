<?php
declare(strict_types=1);
require __DIR__.'/../src/php/ProfileContactChallenge.php';
use MyVocalDiary\ProfileContactChallenge as Challenge;
$s=[];
$c=Challenge::issue($s,'account-a','email',' Test@example.test ');
if($c['contact']!=='test@example.test')throw new RuntimeException('Normalization failed');
if(Challenge::consume($s,'account-b','email',$c['proof'])!==null)throw new RuntimeException('Wrong account accepted');
if(Challenge::consume($s,'account-a','phone',$c['proof'])!==null)throw new RuntimeException('Wrong channel accepted');
if(Challenge::consume($s,'account-a','email',str_repeat('0',64))!==null)throw new RuntimeException('Wrong proof accepted');
try{Challenge::issue($s,'account-a','email','other@example.test');throw new RuntimeException('Rate limit bypassed');}catch(DomainException $e){if($e->getMessage()!=='contact_rate_limited')throw $e;}
if(Challenge::consume($s,'account-a','email',$c['proof'])!=='test@example.test')throw new RuntimeException('Valid proof rejected');
if(Challenge::consume($s,'account-a','email',$c['proof'])!==null)throw new RuntimeException('Replay accepted');
$c=Challenge::issue($s,'account-a','phone','+12025550123');
$s['profileContactChallenge']['expiresAt']=time()-1;
if(Challenge::consume($s,'account-a','phone',$c['proof'])!==null)throw new RuntimeException('Expired proof accepted');
echo "PROFILE_CONTACT_CHALLENGE_TEST_OK\n";
