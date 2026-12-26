import {readFileSync} from 'node:fs';
import assert from 'node:assert/strict';

const read = path => readFileSync(new URL(path, import.meta.url), 'utf8');
const renderer = read('../public/index.php');
const prototype = read('../prototype/registration/index.html');
const endpoint = read('../public/register.php');
const client = read('../public/registration-client.js');
const ui = read('../public/registration-ui.js');

for (const flag of ['registrationEnabled', 'liveRegistrationUi', 'legalDocumentsPublished']) {
  assert.ok(renderer.includes("$config['" + flag + "']"), `missing live gate: ${flag}`);
}
for (const marker of [
  'Прототип интерфейса. Не вводите реальные персональные данные. Данные не отправляются и не сохраняются.',
  'Макет согласий. Юридические документы будут доступны до начала реальной регистрации.',
  'Демонстрационный личный кабинет. Настоящая учётная запись ещё не создана.',
  'Посмотреть макет кабинета'
]) assert.ok(prototype.includes(marker) && renderer.includes(marker), `live renderer must replace prototype marker: ${marker}`);

for (const type of ['terms', 'privacy', 'personal_data_consent', 'cookies']) {
  assert.ok(endpoint.includes("'" + type + "'"), `API must require current legal document: ${type}`);
  assert.ok(ui.includes("'" + type + "'"), `UI must render current legal document: ${type}`);
}
for (const flag of ['emailDeliveryEnabled', 'telegramEnabled']) {
  assert.ok(endpoint.includes("'" + flag + "'"), `API must expose delivery flag: ${flag}`);
  assert.ok(client.includes('this.' + flag), `client must retain delivery flag: ${flag}`);
}
assert.ok(ui.includes("recoveryEntry.hidden=!contactDeliveryAvailable"));
assert.ok(ui.includes("$('open-confirmation').hidden=!contactDeliveryAvailable"));
assert.ok(ui.includes('Доставка подтверждений пока выключена'));
console.log('LIVE_REGISTRATION_UI_CHECKS_OK');
