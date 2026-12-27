#!/usr/bin/env bash
set -euo pipefail
[[ "${CI:-}" == true && "${MVD_SYNTHETIC_TEST_ONLY:-}" == yes && "$MVD_TEST_ORIGIN" == https://localhost:8443 ]] || exit 1
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
base="$MVD_TEST_ORIGIN"
status() { curl --silent --show-error -o "$tmp/response" -w '%{http_code}' "$@"; }
[[ $(status "$base/register.php" -c "$tmp/cookies") == 200 ]]
csrf=$(jq -er .csrf "$tmp/response")
payload=$(jq -c '{action:"register",displayName:"Blocked fixture",contact:"blocked-gate@example.test",password:"synthetic-pass-123",passwordRepeat:"synthetic-pass-123",role:"student",consents:{terms:{accepted:true,version:.documentVersions.terms},personal_data_consent:{accepted:true,version:.documentVersions.personal_data_consent}}}' "$tmp/response")
secret=$(jq -er '.telegramWebhookSecret' "$MVD_TEST_DELIVERY_DIR/keys.json")
denied() {
    [[ $(status "$base/register.php") == 503 ]]
    [[ $(status "$base/register.php" -b "$tmp/cookies" -H "Origin: $base" -H "X-CSRF-Token: $csrf" -H 'Content-Type: application/json' --data "$payload") == 503 ]]
    [[ $(status "$base/legal.php?type=privacy&version=test-v1") == 503 ]]
    [[ $(status "$base/telegram-webhook.php" -H "X-Telegram-Bot-Api-Secret-Token: $secret" --data '{') == 503 ]]
    if php scripts/reg-pending-cleanup.php --preview; then echo 'Closed gate admitted cleanup'; exit 1; fi
}
# Absence is an error, never automatic provisioning. No concurrent traffic in CI.
mv "$MVD_TEST_DELIVERY_DIR/maintenance-gate" "$MVD_TEST_DELIVERY_DIR/maintenance-gate-off"
denied
mv "$MVD_TEST_DELIVERY_DIR/maintenance-gate-off" "$MVD_TEST_DELIVERY_DIR/maintenance-gate"
php scripts/test-http-maintenance.php close
denied
php scripts/test-http-maintenance.php recover
denied
php scripts/test-http-maintenance.php reopen
[[ $(status "$base/register.php") == 200 ]]
[[ $(status "$base/legal.php?type=privacy&version=test-v1") == 200 ]]
php scripts/reg-pending-cleanup.php --preview
echo 'HTTP and CLI admission blocked during interrupted DDL and recovery; reopened after verification'
