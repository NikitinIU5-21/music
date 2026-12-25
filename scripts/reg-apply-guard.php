<?php
declare(strict_types=1);
require_once __DIR__.'/reg-release-plan.php';
require_once __DIR__.'/reg-bootstrap-preview.php';
// Caller must independently authenticate the successful Preview run and hold deployment locks.
function verifyApprovedBootstrap(PDO $pdo,string $home,string $stage,string $target,string $reportDir,string $approvedDigest): array {
    if (!preg_match('/^[a-f0-9]{64}$/D',$approvedDigest) || !preg_match('/^[a-f0-9]{40}$/D',$target)) throw new RuntimeException('Invalid approval identifiers');
    $raw=[];
    foreach (['release.json','baseline.json','SHA256SUMS'] as $name) {
        $path=$reportDir.'/'.$name;
        if (!is_file($path) || is_link($path)) throw new RuntimeException('Missing preview evidence');
        $raw[$name]=file_get_contents($path);
        if ($raw[$name]===false) throw new RuntimeException('Unreadable preview evidence');
    }
    if (!hash_equals($approvedDigest,hash('sha256',$raw['SHA256SUMS']))) throw new RuntimeException('Approval digest mismatch');
    $expected=hash('sha256',$raw['release.json'])."  release.json\n".hash('sha256',$raw['baseline.json'])."  baseline.json\n";
    if (!hash_equals($expected.hash_file('sha256',$reportDir.'/bundle.tar.gz')."  bundle.tar.gz\n",$raw['SHA256SUMS'])) throw new RuntimeException('Preview evidence changed');
    $release=json_decode($raw['release.json'],true,512,JSON_THROW_ON_ERROR);
    $baseline=json_decode($raw['baseline.json'],true,512,JSON_THROW_ON_ERROR);
    if ($release!==releasePlan($stage,'BOOTSTRAP',$target)) throw new RuntimeException('Staged release differs from Preview');
    if ($baseline!==bootstrapPreview($pdo,$home)) throw new RuntimeException('Server baseline differs from Preview');
    return $baseline;
}
