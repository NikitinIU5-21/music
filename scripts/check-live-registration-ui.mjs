import {readFileSync} from 'node:fs';
import assert from 'node:assert/strict';

const read = path => readFileSync(new URL(path, import.meta.url), 'utf8');
const renderer = read('../public/index.php');
const page = read('../public/registration.html');
const endpoint = read('../public/register.php');
const client = read('../public/registration-client.js');
const ui = read('../public/registration-ui.js');
const service = read('../src/php/RegistrationService.php');
const profileMigration = read('../database/mysql/001_registration_profile.sql');

for (const flag of ['registrationEnabled', 'liveRegistrationUi', 'legalDocumentsPublished']) {
  assert.ok(renderer.includes("$config['" + flag + "']"), `missing live gate: ${flag}`);
}
assert.ok(renderer.includes("__DIR__.'/registration.html'"), 'production renderer must use production page, not prototype');
for (const marker of ['Прототип интерфейса', 'Демонстрационный', 'Посмотреть макет кабинета', 'Макет согласий']) {
  assert.ok(!page.includes(marker) && !renderer.includes(marker), `production page contains prototype marker: ${marker}`);
}
assert.ok(!page.includes('Продолжить регистрацию') && !ui.includes('continue-registration') && !ui.includes('resume-form'), 'pending account must use ordinary login');

for (const type of ['terms', 'privacy', 'personal_data_consent', 'cookies']) {
  assert.ok(endpoint.includes("'" + type + "'"), `API must require current legal document: ${type}`);
  assert.ok(ui.includes("'" + type + "'"), `UI must render current legal document: ${type}`);
}
for (const flag of ['emailDeliveryEnabled', 'emailLinkEnabled', 'telegramEnabled']) {
  assert.ok(endpoint.includes("'" + flag + "'"), `API must expose delivery flag: ${flag}`);
  assert.ok(client.includes('this.' + flag), `client must retain delivery flag: ${flag}`);
}
assert.ok(ui.includes("recoveryEntry.hidden=!contactDeliveryAvailable"));
assert.ok(ui.includes("$('open-confirmation').hidden=false"));
assert.ok(ui.includes("$('confirmation-form').hidden=!client.emailLinkEnabled"));
assert.ok(ui.includes("Отправка кодов и подтверждение контактов будут доступны в следующем релизе."));
assert.ok(page.includes('value="teacher"') && page.includes('value="student"') && !page.includes('value="both"'), 'registration must offer only teacher or student');
assert.ok(service.includes("in_array($role,['teacher','student'],true)"), 'backend must enforce teacher/student roles');
assert.ok(profileMigration.includes("ENUM('teacher','student')"), 'database must enforce teacher/student roles');
assert.ok(!ui.includes("loadProfile('onboarding')"), 'pending screen must not load profile features');
assert.ok(ui.includes("status('Вы вошли в предварительный аккаунт. Контакт не подтверждён; доступ ограничен.')"), 'pending login must show restricted status');
assert.ok(client.includes("this.#send({action:'register',displayName,contact,password,passwordRepeat,role,consents:{"));
assert.ok(ui.includes("displayName:$('registration-name').value,contact"));
assert.ok(endpoint.includes("['onboardingToken'=>$login['token']"), 'pending login must create onboarding-only session');
assert.ok(ui.includes("result.scope==='onboarding'"), 'login UI must route pending accounts to onboarding');
console.log('LIVE_REGISTRATION_UI_CHECKS_OK');

import {spawnSync} from 'node:child_process';
const studentsPage=read('../public/students.html');
const studentsModule=studentsPage.match(/<script type="module">([\s\S]*?)<\/script>/)?.[1];
assert.ok(studentsModule,'students UI module missing');
const syntax=spawnSync(process.execPath,['--input-type=module','--check'],{input:studentsModule,encoding:'utf8'});
assert.equal(syntax.status,0,syntax.stderr);
assert.ok(!studentsPage.includes('Анна Смирнова')&&!studentsPage.includes('alexandra@example.com'),'demo data must not ship');
for(const action of ['students_list','students_create','students_update','students_disable','students_restore','students_invite','students_invite_id','students_revoke_invite','student_connections','student_invite_preview','student_invite_accept']){
  assert.ok(endpoint.includes(action)&&client.includes(action),'students action missing: '+action);
}
console.log('STUDENTS_UI_CHECKS_OK');


const calendarPage=read('../public/calendar.html');
const calendarModule=calendarPage.match(/<script type="module">([\s\S]*?)<\/script>/)?.[1];
assert.ok(calendarModule,'calendar UI module missing');
const calendarSyntax=spawnSync(process.execPath,['--input-type=module','--check'],{input:calendarModule,encoding:'utf8'});
assert.equal(calendarSyntax.status,0,calendarSyntax.stderr);
assert.ok(!calendarPage.includes('Анна Смирнова')&&!calendarPage.includes('Александра Петрова'),'no demo data');
for(const action of ['calendar_list','calendar_create'])assert.ok(endpoint.includes(action)&&client.includes(action)&&calendarModule.includes(action));
assert.ok(calendarModule.includes('client.students()')&&calendarModule.includes('textContent'));
console.log('CALENDAR_UI_CHECKS_OK');

import "./check-student-qr.mjs";


const studentPage=read('../public/student.html');
const studentModule=read('../public/student-ui.js');
const studentSyntax=spawnSync(process.execPath,['--input-type=module','--check'],{input:studentModule,encoding:'utf8'});
assert.equal(studentSyntax.status,0,studentSyntax.stderr);
assert.ok(renderer.includes("file_get_contents(__DIR__.'/student-ui.js')"),'student module must be inlined by authenticated renderer');
for(const id of ['home','calendar','teachers','requests','profile'])assert.ok(studentPage.includes('id="'+id+'"'));
const studentIds=[...studentPage.matchAll(/\bid="([^"]+)"/g)].map(m=>m[1]);
assert.equal(new Set(studentIds).size,studentIds.length);
for(const [,id] of studentModule.matchAll(/\$\('([^']+)'\)/g))assert.ok(studentIds.includes(id),'missing DOM target '+id);
assert.ok(!/Александра Петрова|student@example\.com|Имитировать подтверждение/.test(studentPage));
assert.ok(!/\bon(?:click|submit|input|change)=/.test(studentPage),'prototype handlers must be removed');
for(const action of ['student_lessons','student_profile_contacts'])assert.ok(endpoint.includes(action)&&client.includes(action));
console.log('STUDENT_CABINET_UI_CHECKS_OK');
