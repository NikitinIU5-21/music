#!/usr/bin/env bash
set -euo pipefail
: "${MVD_TEST_ORIGIN:?Dedicated synthetic HTTPS test origin required}"
[[ "$MVD_TEST_ORIGIN" == https://* ]] || exit 1
[[ "${MVD_SYNTHETIC_TEST_ONLY:-}" == yes ]] || exit 1
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
url="${MVD_TEST_ORIGIN%/}/register.php"
get() {
  curl --silent --show-error --fail --cookie "$tmp/cookies" --cookie-jar "$tmp/cookies" "$url" > "$tmp/state"
  csrf=$(jq -er '.csrf' "$tmp/state")
}
post() {
  local expected=$1 payload=$2 token=${3:-$csrf}
  local actual
  actual=$(curl --silent --show-error --cookie "$tmp/cookies" --cookie-jar "$tmp/cookies" -H "Origin: $MVD_TEST_ORIGIN" -H 'Content-Type: application/json' -H "X-CSRF-Token: $token" --data "$payload" -o "$tmp/response" -w '%{http_code}' "$url")
  [[ "$actual" == "$expected" ]] || { echo "Action $(jq -r '.action // "register"' <<<"$payload"): expected HTTP $expected, got $actual"; jq -c '{error:.error}' "$tmp/response"; exit 1; }
}
webhook="${MVD_TEST_ORIGIN%/}/telegram-webhook.php"
[[ $(curl --silent --show-error -o /dev/null -w '%{http_code}' "$webhook") == 405 ]]
[[ $(curl --silent --show-error -o /dev/null -w '%{http_code}' -H 'Content-Type: application/json' --data '{}' "$webhook") == 403 ]]
if [[ -n "${MVD_TEST_DELIVERY_DIR:-}" ]]; then
  secret=$(jq -er '.telegramWebhookSecret' "$MVD_TEST_DELIVERY_DIR/keys.json")
  [[ $(curl --silent --show-error -o /dev/null -w '%{http_code}' -H "X-Telegram-Bot-Api-Secret-Token: $secret" --data '{' "$webhook") == 400 ]]
  [[ $(curl --silent --show-error -o /dev/null -w '%{http_code}' -H "X-Telegram-Bot-Api-Secret-Token: $secret" --data '{}' "$webhook") == 503 ]]
fi
get
jq -e '.scope=="guest"' "$tmp/state" >/dev/null
if [[ -n "${MVD_TEST_DELIVERY_DIR:-}" ]]; then
  jq -e '.documentVersions.privacy=="test-v1" and .documentVersions.cookies=="test-v1"' "$tmp/state" >/dev/null
  for type in privacy cookies; do
    bytes=$(curl --silent --show-error --fail "${MVD_TEST_ORIGIN%/}/legal.php?type=$type&version=test-v1")
    [[ "$bytes" == "synthetic $type" ]]
  done
  [[ $(curl --silent --show-error -o /dev/null -w '%{http_code}' "${MVD_TEST_ORIGIN%/}/legal.php?type=privacy&version=missing") == 404 ]]
fi
payload=$(jq -c '{action:"register",displayName:"Synthetic HTTP test",contact:"pending-login@example.test",password:"synthetic-pass-123",passwordRepeat:"synthetic-pass-123",role:"student",consents:{terms:{accepted:true,version:.documentVersions.terms},personal_data_consent:{accepted:true,version:.documentVersions.personal_data_consent}}}' "$tmp/state")
post 401 '{"action":"notification_link_status"}'
post 401 '{"action":"begin_notification_link"}'
post 401 '{"action":"confirm_notification_link"}'
post 401 '{"action":"unlink_notification"}'
post 401 '{"action":"consent_history"}'
post 401 '{"action":"export_personal_data"}'
post 401 '{"action":"request_account_deletion","confirmed":true}'
post 401 '{"action":"students_list"}'
post 401 '{"action":"student_connections"}'
post 401 '{"action":"student_lessons","from":"2030-01-07"}'
post 401 '{"action":"student_profile_contacts"}'
[[ $(curl --silent --show-error -o /dev/null -w '%{http_code}' "${MVD_TEST_ORIGIN%/}/?view=student") == 302 ]]
post 401 '{"action":"students_update"}'
post 401 '{"action":"calendar_list","from":"2027-01-04"}'
post 401 '{"action":"calendar_move","id":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","date":"2030-01-07","time":"10:00","duration":60}'
post 401 '{"action":"calendar_cancel","id":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","confirmed":true}'
post 401 '{"action":"get_profile"}'
post 401 '{"action":"update_profile","displayName":"Forbidden"}'
post 400 "$payload" invalid
jq -e '.error=="session_expired"' "$tmp/response" >/dev/null
post 400 "$(jq -c '.contact="wrong-address"' <<<"$payload")"
jq -e '.error=="invalid_contact"' "$tmp/response" >/dev/null
post 400 "$(jq -c '.role="unknown"' <<<"$payload")"
jq -e '.error=="invalid_role"' "$tmp/response" >/dev/null
post 400 "$(jq -c '.passwordRepeat="different-synthetic-password"' <<<"$payload")"
jq -e '.error=="password_mismatch"' "$tmp/response" >/dev/null
post 201 "$payload"
get
jq -e '.scope=="onboarding"' "$tmp/state" >/dev/null
# Simulate browser closure: keep the separate resume cookie, discard the short session cookie.
old_resume=$(awk '$6=="__Host-mvd-resume"{print $7}' "$tmp/cookies")
[[ "$old_resume" =~ ^r1_[a-f0-9]{64}$ ]]
awk '$6!="__Host-mvd"' "$tmp/cookies" > "$tmp/cookies.next"
mv "$tmp/cookies.next" "$tmp/cookies"
get
jq -e '.scope=="guest" and .resumeAvailable==true' "$tmp/state" >/dev/null
post 401 '{"action":"resume_registration","password":"wrong-synthetic-password"}'
post 200 '{"action":"resume_registration","password":"synthetic-pass-123"}'
get
jq -e '.scope=="onboarding" and .resumeAvailable==false' "$tmp/state" >/dev/null
new_resume=$(awk '$6=="__Host-mvd-resume"{print $7}' "$tmp/cookies")
[[ "$new_resume" =~ ^r1_[a-f0-9]{64}$ && "$new_resume" != "$old_resume" ]]
# A replayed, rotated continuation credential must not restore the pending account.
awk -v old="$old_resume" 'BEGIN{OFS="\t"} $6=="__Host-mvd-resume"{$7=old} $6!="__Host-mvd"{print}' "$tmp/cookies" > "$tmp/cookies.next"
mv "$tmp/cookies.next" "$tmp/cookies"
get
jq -e '.scope=="guest" and .resumeAvailable==true' "$tmp/state" >/dev/null
post 401 '{"action":"resume_registration","password":"synthetic-pass-123"}'
# Restore the latest credential and prove it can still resume after another browser close.
awk -v current="$new_resume" 'BEGIN{OFS="\t"} $6=="__Host-mvd-resume"{$7=current} $6!="__Host-mvd"{print}' "$tmp/cookies" > "$tmp/cookies.next"
mv "$tmp/cookies.next" "$tmp/cookies"
get
post 200 '{"action":"resume_registration","password":"synthetic-pass-123"}'
get
jq -e '.scope=="onboarding"' "$tmp/state" >/dev/null
post 401 '{"action":"notification_link_status"}'
post 401 '{"action":"begin_notification_link"}'
post 401 '{"action":"confirm_notification_link"}'
post 401 '{"action":"unlink_notification"}'
if [[ -n "${MVD_TEST_DELIVERY_DIR:-}" ]]; then
  touch "$MVD_TEST_DELIVERY_DIR/disable-delivery"
  post 503 '{"action":"issue_contact","contact":"disabled@example.test"}'
  jq -e '.error=="delivery_unavailable"' "$tmp/response" >/dev/null
  post 503 '{"action":"issue_telegram","phone":"+12025550123"}'
  jq -e '.error=="delivery_unavailable"' "$tmp/response" >/dev/null
  post 401 '{"action":"begin_notification_link"}'
  rm "$MVD_TEST_DELIVERY_DIR/disable-delivery"
fi
post 200 '{"action":"get_profile"}'
jq -e '.profile.displayName=="Synthetic HTTP test" and .profile.role=="student"' "$tmp/response" >/dev/null
post 400 '{"action":"update_profile","displayName":""}'
post 200 '{"action":"update_profile","displayName":"Новое имя","role":"teacher","subjectId":"other"}'
jq -e '.profile.displayName=="Новое имя" and .profile.role=="student"' "$tmp/response" >/dev/null
post 200 '{"action":"consent_history","subjectId":"other"}'
jq -e '.events|length==2' "$tmp/response" >/dev/null
post 400 '{"action":"consent_history","after":-1}'
post 401 '{"action":"export_personal_data"}'
post 400 '{"action":"request_account_deletion","confirmed":false}'
post 503 '{"action":"request_account_deletion","confirmed":true}'
post 409 "$payload"
post 200 '{"action":"logout"}'
get
jq -e '.scope=="guest"' "$tmp/state" >/dev/null
# Duplicate pending contact is a neutral registration rejection, not an outage.
post 409 "$payload"
jq -e '.error=="registration_not_completed" and (has("subjectId")|not)' "$tmp/response" >/dev/null
# Ordinary login resumes pending accounts with onboarding-only scope.
pending_login=$(jq -nc '{action:"login",contact:"pending-login@example.test",password:"synthetic-pass-123"}')
post 401 "$(jq -c '.password="wrong-synthetic-password"' <<<"$pending_login")"
post 200 "$pending_login"
get
jq -e '.scope=="onboarding" and .resumeAvailable==false' "$tmp/state" >/dev/null
post 200 '{"action":"get_profile"}'
jq -e '.profile.displayName=="Новое имя" and .profile.role=="student"' "$tmp/response" >/dev/null
post 401 '{"action":"export_personal_data"}'
post 200 '{"action":"logout"}'
get
jq -e '.scope=="guest"' "$tmp/state" >/dev/null
echo 'HTTP registration, CSRF, onboarding and logout passed'

# Optional synthetic delivery adapter; never use real email/SMS.
if [[ -n "${MVD_TEST_DELIVERY_DIR:-}" ]]; then
  : "${MVD_TEST_CONTACT:?Synthetic contact required}"
  [[ "$MVD_TEST_CONTACT" == *@example.test ]] || exit 1
  activated_payload=$(jq -c --arg contact "$MVD_TEST_CONTACT" '.contact=$contact' <<<"$payload")
  post 201 "$activated_payload"
  get
  post 200 '{"action":"get_profile"}'
  jq -e '.profile.displayName=="Synthetic HTTP test"' "$tmp/response" >/dev/null
  post 200 '{"action":"update_profile","displayName":"Before activation"}'
  post 200 "$(jq -nc --arg contact "$MVD_TEST_CONTACT" '{action:"issue_contact",contact:$contact}')"
  code=$(jq -er '.code | tostring | select(test("^[0-9]{6}$"))' "$MVD_TEST_DELIVERY_DIR/contact.json")
  post 200 "$(jq -nc --arg code "$code" '{action:"confirm_contact",code:$code}')"
  get
  jq -e '.scope=="authenticated"' "$tmp/state" >/dev/null
  post 403 '{"action":"students_list"}'
  post 403 '{"action":"students_update"}'
  post 200 '{"action":"student_connections"}'
  student_account_id=$(jq -er '.accountId' "$tmp/response")
  post 403 '{"action":"calendar_list","from":"2027-01-04"}'
  post 403 '{"action":"calendar_move","id":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","date":"2030-01-07","time":"10:00","duration":60}'
  post 403 '{"action":"calendar_cancel","id":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","confirmed":true}'
  post 200 '{"action":"get_profile"}'
  jq -e '.profile.displayName=="Before activation"' "$tmp/response" >/dev/null
  post 200 '{"action":"export_personal_data","subjectId":"other"}'
  jq -e --arg contact "$MVD_TEST_CONTACT" '.role=="student" and .auth.account.displayName=="Before activation" and (.auth.contacts|any(.value==$contact)) and (.consentHistory|length==2)' "$tmp/response" >/dev/null
  jq -e '[..|objects|keys[]]|all(.!="passwordHash" and .!="envelope" and .!="token")' "$tmp/response" >/dev/null
  post 401 '{"action":"begin_notification_link","contact":"unknown@example.test","password":"wrong-password"}'
  post 401 '{"action":"unlink_notification","contact":"unknown@example.test","password":"wrong-password","confirmed":true}'
  post 200 '{"action":"update_profile","displayName":"After activation"}'
  post 200 '{"action":"logout"}'
  get
  login=$(jq -nc --arg contact "$MVD_TEST_CONTACT" '{action:"login",contact:$contact,password:"synthetic-pass-123"}')
  post 200 "$login"
  get
  jq -e '.scope=="authenticated"' "$tmp/state" >/dev/null
  post 200 '{"action":"get_profile"}'
  jq -e '.profile.displayName=="After activation" and .profile.role=="student"' "$tmp/response" >/dev/null
  post 200 '{"action":"logout"}'
  get
  touch "$MVD_TEST_DELIVERY_DIR/disable-delivery"
  post 503 '{"action":"request_recovery","contact":"disabled@example.test"}'
  jq -e '.error=="delivery_unavailable"' "$tmp/response" >/dev/null
  post 503 '{"action":"issue_telegram_recovery","phone":"+12025550123"}'
  jq -e '.error=="delivery_unavailable"' "$tmp/response" >/dev/null
  rm "$MVD_TEST_DELIVERY_DIR/disable-delivery"
  post 200 "$(jq -nc --arg contact "$MVD_TEST_CONTACT" '{action:"request_recovery",contact:$contact}')"
  token=$(jq -er '.token | select(test("^[a-f0-9]{64}$"))' "$MVD_TEST_DELIVERY_DIR/reset.json")
  post 200 "$(jq -nc --arg token "$token" '{action:"reset_password",token:$token,newPassword:"synthetic-new-pass-456",passwordRepeat:"synthetic-new-pass-456"}')"
  get
  post 401 "$login"
  post 200 "$(jq -c '.password="synthetic-new-pass-456"' <<<"$login")"
  get
  post 200 '{"action":"notification_link_status"}'
  jq -e '.linked==false' "$tmp/response" >/dev/null
  credentials=$(jq -nc --arg contact "$MVD_TEST_CONTACT" '{contact:$contact,password:"synthetic-new-pass-456"}')
  post 200 "$(jq -c '.action="begin_notification_link"' <<<"$credentials")"
  link=$(jq -er '.url' "$tmp/response")
  code=$(php "$(dirname "$0")/claim-http-notification.php" "$link")
  post 200 "$(jq -c --arg code "$code" '.+{action:"confirm_notification_link",confirmed:true,code:$code}' <<<"$credentials")"
  post 200 '{"action":"notification_link_status"}'
  jq -e '.linked==true' "$tmp/response" >/dev/null
  post 200 "$(jq -c '.+{action:"unlink_notification",confirmed:true}' <<<"$credentials")"
  jq -e '.linked==false' "$tmp/response" >/dev/null
  post 200 '{"action":"logout"}'
  echo 'HTTP notification binding lifecycle passed'
  echo 'HTTP confirmation, login and password recovery passed'
  # Independent synthetic scenario: the preceding auth lifecycle consumes the 10-login source quota.
  php -r 'if(getenv("CI")!=="true"||getenv("MVD_SYNTHETIC_TEST_ONLY")!=="yes"||!str_contains(getenv("TEST_MYSQL_DSN"),"dbname=myvocaldiary_test;"))exit(1);$pdo=new PDO(getenv("TEST_MYSQL_DSN"),getenv("TEST_MYSQL_USER"),getenv("TEST_MYSQL_PASSWORD"),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$pdo->prepare("DELETE FROM shared_rate_limit_buckets WHERE application_id=?")->execute(["myvocaldiary"]);'
  touch "$MVD_TEST_DELIVERY_DIR/enable-email-link" "$MVD_TEST_DELIVERY_DIR/disable-delivery"
  get
  jq -e '.emailLinkEnabled==true and .emailDeliveryEnabled==false' "$tmp/state" >/dev/null
  link_payload=$(jq -c '.contact="email-link@example.test"|.role="teacher"' <<<"$payload")
  post 201 "$link_payload"
  jq -e '.created==true and .emailLinkSent==true and (has("claimId")|not) and (has("credential")|not)' "$tmp/response" >/dev/null
  get
  post 429 '{"action":"issue_email_link","contact":"different@example.test"}'
  post 429 '{"action":"issue_email_link","contact":"email-link@example.test"}'
  jq -e '.link|startswith("https://localhost:8443/#verify-email=")' "$MVD_TEST_DELIVERY_DIR/email-link.json" >/dev/null
  proof=$(jq -c '{action:"confirm_email_link",claimId,credential,proof}' "$MVD_TEST_DELIVERY_DIR/email-link.json")
  post 200 '{"action":"logout"}'
  get
  post 401 "$proof"
  post 200 '{"action":"login","contact":"email-link@example.test","password":"synthetic-pass-123"}'
  get
  post 200 "$proof"
  get
  jq -e '.scope=="authenticated"' "$tmp/state" >/dev/null
  post 401 "$proof"
  post 200 '{"action":"get_profile"}'
  jq -e '.profile.role=="teacher"' "$tmp/response" >/dev/null
  post 403 '{"action":"student_lessons","from":"2030-01-07"}'
  post 403 '{"action":"student_profile_contacts"}'
  [[ $(curl --silent --show-error --cookie "$tmp/cookies" -o /dev/null -w '%{http_code}' "${MVD_TEST_ORIGIN%/}/?view=student") == 302 ]]

  post 200 '{"action":"calendar_list","from":"2030-01-07"}'
  jq -e '.lessons==[]' "$tmp/response" >/dev/null
  post 200 '{"action":"students_create","firstName":"Calendar","lastName":"Fixture"}'
  student_id=$(jq -er '.students[0].id' "$tmp/response")
  booking=$(jq -nc --arg id "$student_id" '{action:"calendar_create",studentId:$id,date:"2030-01-07",time:"10:00",duration:60}')
  post 201 "$booking"
  lesson_id=$(jq -er '.id' "$tmp/response")
  post 409 "$(jq -c '.time="10:30"' <<<"$booking")"
  jq -e '.error=="lesson_overlap"' "$tmp/response" >/dev/null
  post 201 "$(jq -c '.time="11:00"' <<<"$booking")"
  post 404 "$(jq -c '.studentId="aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"' <<<"$booking")"
  post 400 "$(jq -c '.duration=20' <<<"$booking")"
  post 200 '{"action":"calendar_list","from":"2030-01-07"}'
  jq -e --arg id "$lesson_id" '.lessons|length==2 and .[0].id==$id and .[0].studentName=="Calendar Fixture"' "$tmp/response" >/dev/null
  # Move preserves the id; overlap validation excludes the lesson itself but not another.
  move=$(jq -nc --arg id "$lesson_id" '{action:"calendar_move",id:$id,date:"2030-01-07",time:"10:00",duration:60}')
  post 200 "$move"
  post 409 "$(jq -c '.time="10:30"' <<<"$move")"
  post 404 "$(jq -c '.id="aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"' <<<"$move")"
  post 200 "$(jq -c '.date="2030-01-08"|.time="14:00"|.duration=90' <<<"$move")"
  post 200 '{"action":"calendar_list","from":"2030-01-07"}'
  jq -e --arg id "$lesson_id" '.lessons|length==2 and .[1].id==$id and .[1].date=="2030-01-08" and .[1].time=="14:00" and .[1].duration==90' "$tmp/response" >/dev/null
  cancel=$(jq -nc --arg id "$lesson_id" '{action:"calendar_cancel",id:$id,confirmed:true}')
  post 400 "$(jq -c '.confirmed=false' <<<"$cancel")"
  post 404 "$(jq -c '.id="aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"' <<<"$cancel")"
  post 200 "$cancel"
  post 409 "$cancel"
  post 409 "$move"
  post 201 "$(jq -c '.date="2030-01-08"|.time="14:00"|.duration=90' <<<"$booking")"
  page=$(curl --silent --show-error --fail --cookie "$tmp/cookies" "${MVD_TEST_ORIGIN%/}/?view=calendar")
  [[ "$page" == *"Календарь преподавателя"* ]]
  post 200 "$(jq -nc --arg id "$student_id" '{action:"students_disable",id:$id,confirmed:true}')"
  post 200 '{"action":"calendar_list","from":"2030-01-07"}'
  jq -e '.lessons|length==3 and all(.status=="cancelled")' "$tmp/response" >/dev/null
  post 404 "$booking"
  echo 'HTTP teacher calendar lifecycle passed'
  post 200 "$(jq -nc --arg id "$student_id" '{action:"students_restore",id:$id}')"
  post 200 "$(jq -nc --arg id "$student_id" '{action:"students_update",id:$id,firstName:"Updated",lastName:"Fixture",phone:"+12025550123",email:"card@example.test",note:"Fixture note"}')"
  jq -e --arg id "$student_id" '.students[0].id==$id and .students[0].firstName=="Updated" and .students[0].note=="Fixture note"' "$tmp/response" >/dev/null
  post 200 "$(jq -nc --arg id "$student_id" '{action:"students_invite",id:$id}')"
  old_code=$(jq -er '.invitation.code' "$tmp/response")
  post 200 "$(jq -nc --arg id "$student_id" --arg account "$student_account_id" '{action:"students_invite_id",id:$id,accountId:$account}')"
  jq -e '.students[0].invitationStatus=="targeted"' "$tmp/response" >/dev/null
  post 200 '{"action":"logout"}'
  get
  post 200 "$(jq -c '.password="synthetic-new-pass-456"' <<<"$login")"
  get
  post 409 "$(jq -nc --arg code "$old_code" '{action:"student_invite_preview",code:$code}')"
  post 200 '{"action":"student_connections"}'
  jq -e --arg id "$student_id" '.connections|any(.id==$id and .status=="pending")' "$tmp/response" >/dev/null
  post 400 "$(jq -nc --arg id "$student_id" '{action:"student_invite_accept",id:$id,confirmed:false}')"
  post 200 "$(jq -nc --arg id "$student_id" '{action:"student_invite_accept",id:$id,confirmed:true}')"
  jq -e --arg id "$student_id" '.connections|any(.id==$id and .status=="connected")' "$tmp/response" >/dev/null
  post 409 "$(jq -nc --arg id "$student_id" '{action:"student_invite_accept",id:$id,confirmed:true}')"
  echo 'HTTP student invitation confirmation passed'
  page=$(curl --silent --show-error --fail --cookie "$tmp/cookies" "${MVD_TEST_ORIGIN%/}/?view=student")
  [[ "$page" == *"Мой вокальный дневник"* && "$page" == *"import {RegistrationClient}"* && "$page" != *'src="./student-ui.js"'* ]]
  post 200 '{"action":"student_lessons","from":"2030-01-07"}'
  jq -e --arg id "$student_id" '.lessons|length==3 and all(.connectionId==$id and .status=="cancelled")' "$tmp/response" >/dev/null
  post 400 '{"action":"student_lessons","from":"2030-02-30"}'
  post 200 '{"action":"student_profile_contacts"}'
  jq -e --arg contact "$MVD_TEST_CONTACT" '.contacts|any(.channel=="email" and .value==$contact and .verified==true)' "$tmp/response" >/dev/null
  echo 'HTTP student cabinet lifecycle passed'
  # Existing contact verification: real HTTP boundary with synthetic delivery only.
  rm "$MVD_TEST_DELIVERY_DIR/disable-delivery"
  php "$(dirname "$0")/profile-http-fixture.php" seed "$MVD_TEST_CONTACT"
  post 200 '{"action":"student_profile_contacts"}'
  jq -e '.contacts|any(.channel=="email" and .value=="profile-change@example.test" and .verified==false)' "$tmp/response" >/dev/null
  reauth=$(jq -nc --arg contact "$MVD_TEST_CONTACT" '{action:"issue_profile_contact",channel:"email",contact:$contact,password:"synthetic-new-pass-456"}')
  post 400 "$reauth" invalid
  post 401 "$(jq -c '.password="wrong-password"' <<<"$reauth")"
  post 200 "$reauth"
  jq -e '.issued==true and (has("proof")|not)' "$tmp/response" >/dev/null
  profile_proof=$(jq -er '.proof|select(test("^[a-f0-9]{64}$"))' "$MVD_TEST_DELIVERY_DIR/profile-email.json")
  profile_confirm=$(jq -nc --arg proof "$profile_proof" '{action:"confirm_profile_contact",channel:"email",proof:$proof}')
  post 400 "$(jq -c '.proof="incorrect"' <<<"$profile_confirm")"
  post 200 "$profile_confirm"
  post 400 "$profile_confirm"
  post 200 '{"action":"student_profile_contacts"}'
  jq -e '.contacts|any(.value=="profile-change@example.test" and .verified==true)' "$tmp/response" >/dev/null
  post 200 '{"action":"logout"}'
  get
  post 401 "$profile_confirm"
  post 200 "$(jq -c '.password="synthetic-new-pass-456"' <<<"$login")"
  get
  post 200 "$(jq -c '.channel="phone"' <<<"$reauth")"
  profile_link=$(jq -er '.url' "$tmp/response")
  post 400 '{"action":"confirm_profile_contact","channel":"phone"}'
  php "$(dirname "$0")/profile-http-fixture.php" prove "$profile_link"
  post 200 '{"action":"confirm_profile_contact","channel":"phone"}'
  post 400 '{"action":"confirm_profile_contact","channel":"phone"}'
  post 200 '{"action":"student_profile_contacts"}'
  jq -e '.contacts|any(.value=="+12025550123" and .verified==true)' "$tmp/response" >/dev/null
  echo 'HTTP existing profile email and phone verification passed'
  # Independent synthetic scenario; reset only the disposable application's throttle buckets.
  php -r 'if(getenv("CI")!=="true"||getenv("MVD_SYNTHETIC_TEST_ONLY")!=="yes"||!str_contains(getenv("TEST_MYSQL_DSN"),"dbname=myvocaldiary_test;"))exit(1);$pdo=new PDO(getenv("TEST_MYSQL_DSN"),getenv("TEST_MYSQL_USER"),getenv("TEST_MYSQL_PASSWORD"),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$pdo->prepare("DELETE FROM shared_rate_limit_buckets WHERE application_id=?")->execute(["myvocaldiary"]);'
  post 200 '{"action":"logout"}'
  get
  post 200 "$(jq -c '.password="synthetic-new-pass-456"' <<<"$login")"
  get
  post 200 "$(jq -c '.newContact="profile-replaced@example.test"' <<<"$reauth")"
  profile_proof=$(jq -er '.proof|select(test("^[a-f0-9]{64}$"))' "$MVD_TEST_DELIVERY_DIR/profile-email.json")
  post 200 '{"action":"student_profile_contacts"}'
  jq -e '(.contacts|any(.value=="profile-change@example.test" and .verified==true and .primary==true)) and (.contacts|all(.value!="profile-replaced@example.test"))' "$tmp/response" >/dev/null
  post 200 "$(jq -nc --arg proof "$profile_proof" '{action:"confirm_profile_contact",channel:"email",proof:$proof}')"
  post 200 '{"action":"student_profile_contacts"}'
  jq -e '(.contacts|any(.value=="profile-replaced@example.test" and .verified==true and .primary==true)) and (.contacts|all(.value!="profile-change@example.test"))' "$tmp/response" >/dev/null
  post 200 '{"action":"logout"}'
  get
  post 401 '{"action":"login","contact":"profile-change@example.test","password":"synthetic-new-pass-456"}'
  post 200 '{"action":"login","contact":"profile-replaced@example.test","password":"synthetic-new-pass-456"}'
  get
  post 200 '{"action":"issue_profile_contact","channel":"phone","newContact":"+12025550129","contact":"profile-replaced@example.test","password":"synthetic-new-pass-456"}'
  replacement_link=$(jq -er '.url' "$tmp/response")
  post 400 '{"action":"confirm_profile_contact","channel":"phone"}'
  post 200 '{"action":"student_profile_contacts"}'
  jq -e '(.contacts|any(.value=="+12025550123" and .verified==true)) and (.contacts|all(.value!="+12025550129"))' "$tmp/response" >/dev/null
  php "$(dirname "$0")/profile-http-fixture.php" prove-replacement "$replacement_link"
  post 200 '{"action":"confirm_profile_contact","channel":"phone"}'
  post 200 '{"action":"student_profile_contacts"}'
  jq -e '(.contacts|any(.value=="+12025550129" and .verified==true and .primary==true)) and (.contacts|all(.value!="+12025550123"))' "$tmp/response" >/dev/null
  post 200 '{"action":"logout"}'
  get
  post 401 '{"action":"login","contact":"+12025550123","password":"synthetic-new-pass-456"}'
  post 200 '{"action":"login","contact":"+12025550129","password":"synthetic-new-pass-456"}'
  get
  echo 'HTTP profile email and phone replacement passed'
  touch "$MVD_TEST_DELIVERY_DIR/disable-delivery"


  post 200 '{"action":"logout"}'
  rm "$MVD_TEST_DELIVERY_DIR/enable-email-link" "$MVD_TEST_DELIVERY_DIR/disable-delivery"
  echo 'HTTP email link automatic delivery, cooldown, pending login and activation passed'
fi

