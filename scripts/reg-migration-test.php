<?php
declare(strict_types=1);
require __DIR__.'/reg-migration-executor.php';
require __DIR__.'/reg-installed-migration.php';
if (getenv('CI') !== 'true' || getenv('MVD_SYNTHETIC_TEST_ONLY') !== 'yes') exit(1);
$db=['dsn'=>'mysql:host=127.0.0.1;port=3306;dbname=myvocaldiary_test;charset=utf8mb4','user'=>'mvd_fixture','password'=>'fixture-only-password'];
$pdo = new PDO($db['dsn'],$db['user'],$db['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$root = dirname(__DIR__);
function check(bool $ok): void { if (!$ok) throw new RuntimeException('Assertion failed'); }
function rejected(callable $fn): void {
    try { $fn(); } catch (RuntimeException $e) { return; }
    throw new LogicException('Expected rejection');
}
$plan = migrationPlan($root);
check(count($plan) === 23);
check($plan[20]['id'] === 'mvd/005_teacher_week');
check($plan[21]['id'] === 'mvd/006_teacher_exceptions');
check($plan[22]['id'] === 'mvd/007_booking_status');
check(executeFixtureMigrations($pdo,$root,19) === 19);
$entry=$plan[19];
$studentPlan=array_slice($plan,0,20);
check(installedMigrationDelta(array_slice($plan,0,19),array_slice($plan,0,20),[STUDENT_MIGRATION_ID],true)===[$entry]);
$pdo->exec("INSERT INTO mvd_registration_profiles VALUES ('myvocaldiary','teacher-fixture','teacher',1)");
$pdo->exec("INSERT INTO mvd_teacher_students VALUES ('myvocaldiary','teacher-fixture','0123456789abcdef0123456789abcdef','Existing','Student',1,1)");
rejected(fn()=>applyStudentMigration($pdo,$root,$studentPlan,$entry,'/no-backup',str_repeat('a',40)));
check((int)$pdo->query("SELECT GET_LOCK('mvd_u3753675_deploy',0)")->fetchColumn()===1);
$backupRoot=sys_get_temp_dir().'/mvd-backup-test-'.bin2hex(random_bytes(12));
mkdir($backupRoot,0700);
try {
    $backup=backupStudentMigration($pdo,$db,$backupRoot,str_repeat('a',40),$backupRoot);
    $receipt=json_decode(file_get_contents($backup.'/verified.json'),true,512,JSON_THROW_ON_ERROR);
    $dump=file_get_contents($backup.'/database.sql');
    check($receipt['sha256']===hash('sha256',$dump) && $receipt['tables']===29);
    check(str_contains($dump,'mvd_teacher_students') && str_contains($dump,'0123456789abcdef0123456789abcdef') && !str_contains($dump,'invitation_hash'));
    check((fileperms($backup.'/database.sql')&0777)===0600);
    rejected(fn()=>applyStudentMigration($pdo,$root,$plan,$entry,'/no-backup',str_repeat('a',40)));
    $bad=$entry; $bad['sha256']=str_repeat('0',64);
    rejected(fn()=>applyStudentMigration($pdo,$root,$plan,$bad,$backup,str_repeat('a',40)));
    applyStudentMigration($pdo,$root,$studentPlan,$entry,$backup,str_repeat('a',40));
    check($pdo->query("SELECT first_name FROM mvd_teacher_students WHERE student_id='0123456789abcdef0123456789abcdef'")->fetchColumn()==='Existing');
    check(count($pdo->query('SHOW TABLES')->fetchAll())===29);
    check($pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mvd_teacher_students' AND COLUMN_NAME='invitation_hash'")->fetchColumn()==1);
    rejected(fn()=>applyStudentMigration($pdo,$root,$plan,$entry,$backup,str_repeat('a',40)));
    check(count(inspectMigrationJournal($pdo,$plan)['pending'])===3);
    check(inspectMigrationJournal($pdo,array_slice($plan,0,20))['pending']===[]);
    echo "INSTALLED_MIGRATION_004_BACKUP_AND_APPLY_OK\n";
    $delta=installedMigrationDelta($studentPlan,$plan,BOOKING_MIGRATIONS,true);
    check($delta===array_slice($plan,20));
    rejected(fn()=>installedMigrationDelta($studentPlan,$plan,BOOKING_MIGRATIONS,false));
    $bookingBackup=backupStudentMigration($pdo,$db,$backupRoot,str_repeat("b",40),$backupRoot);
    foreach ($delta as $i=>$migration) {
        applyStudentMigration($pdo,$root,array_slice($plan,0,21+$i),$migration,$bookingBackup,str_repeat("b",40));
    }
    check(inspectMigrationJournal($pdo,$plan)["pending"]===[]);
    check(str_contains($pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mvd_teacher_lessons' AND COLUMN_NAME='status'")->fetchColumn(),"pending"));
    echo "INSTALLED_MIGRATIONS_005_007_BACKUP_AND_APPLY_OK\n";
} finally {
    $pdo->query("SELECT RELEASE_LOCK('mvd_u3753675_deploy')");
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($backupRoot,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); }
    rmdir($backupRoot);
}
check(executeFixtureMigrations($pdo,$root) === 0);
check($pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mvd_registration_profiles' AND COLUMN_NAME='typical_week'")->fetchColumn()==1);
check(executeFixtureMigrations($pdo,$root) === 0);
$pdo->exec("UPDATE mvd_deploy_migrations SET status='failed' WHERE sequence_no=1");
rejected(fn()=>executeFixtureMigrations($pdo,$root));
$pdo->exec("UPDATE mvd_deploy_migrations SET status='applied', sha256=REPEAT('0',64) WHERE sequence_no=1");
rejected(fn()=>executeFixtureMigrations($pdo,$root));
echo "MIGRATION_TEST_OK\n";

