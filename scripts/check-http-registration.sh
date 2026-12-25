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
  [[ "$actual" == "$expected" ]] || { echo "Expected HTTP $expected, got $actual"; exit 1; }
}
get
jq -e '.scope=="guest"' "$tmp/state" >/dev/null
payload=$(jq -c '{action:"register",displayName:"Synthetic HTTP test",password:"synthetic-pass-123",passwordRepeat:"synthetic-pass-123",role:"student",consents:{terms:{accepted:true,version:.documentVersions.terms},personal_data_consent:{accepted:true,version:.documentVersions.personal_data_consent}}}' "$tmp/state")
post 400 "$payload" invalid
post 201 "$payload"
get
jq -e '.scope=="onboarding"' "$tmp/state" >/dev/null
post 409 "$payload"
post 200 '{"action":"logout"}'
get
jq -e '.scope=="guest"' "$tmp/state" >/dev/null
echo 'HTTP registration, CSRF, onboarding and logout passed'
