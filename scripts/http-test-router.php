<?php
declare(strict_types=1);
if(getenv('CI')!=='true'||getenv('MVD_SYNTHETIC_TEST_ONLY')!=='yes'||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'){http_response_code(403);exit;}
$_SERVER['HTTPS']='on';
return false;
