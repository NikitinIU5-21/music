<?php
declare(strict_types=1);
require __DIR__.'/reg-release-plan.php';
$root = dirname(__DIR__);
$target = str_repeat('a',40);
$a = releasePlan($root,'BOOTSTRAP',$target);
$b = releasePlan($root,'BOOTSTRAP',$target);
if ($a !== $b || count($a['migrations']) !== 17 || !isset($a['files']['composer.lock'],$a['files']['public/index.php'])) {
    throw new RuntimeException('Invalid release manifest');
}
try {
    releasePlan($root,'invalid',$target);
    throw new LogicException('Invalid baseline accepted');
} catch (RuntimeException $e) {
    if ($e->getMessage() !== 'Invalid release identifiers') throw $e;
}
echo "RELEASE_PLAN_TEST_OK\n";
