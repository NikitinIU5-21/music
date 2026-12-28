#!/usr/bin/env bash
set -euo pipefail
umask 077
case "${1:-preflight}" in
  preflight) source_file=scripts/reg-preflight.php ;;
  installed-sha) source_file=scripts/reg-installed-sha.php ;;
  bootstrap-preview) source_file=scripts/reg-bootstrap-remote.php ;;
  installed-preview) source_file=scripts/reg-installed-preview.php ;;
  *) exit 2 ;;
esac
: "${MVD_SSH_HOST:?}" "${MVD_SSH_USER:?}" "${MVD_SSH_KEY:?}" "${MVD_SSH_KNOWN_HOSTS:?}"
port="${MVD_SSH_PORT:-22}"
[[ "$MVD_SSH_HOST" =~ ^[a-zA-Z0-9][a-zA-Z0-9.-]*$ ]]
[[ "$MVD_SSH_USER" == u3753675 ]]
[[ "$port" =~ ^[0-9]{1,5}$ ]]
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
printf '%s\n' "$MVD_SSH_KEY" > "$tmp/key"
printf '%s\n' "$MVD_SSH_KNOWN_HOSTS" > "$tmp/known_hosts"
if [[ "$source_file" == scripts/reg-bootstrap-remote.php ]]; then
  php -r '
    foreach (["reg-bootstrap-legal","reg-bootstrap-remote"] as $name) {
        $code=file_get_contents("scripts/".$name.".php");
        if (!$code) exit(1);
        echo preg_replace("~^<\\?php\\s*(declare\\(strict_types=1\\);)?~","",$code),PHP_EOL;
    }' > "$tmp/preview.php"
  php -l "$tmp/preview.php" >&2
  source_file="$tmp/preview.php"
fi
if [[ "$source_file" == scripts/reg-installed-preview.php ]]; then
  php -r '
    require "scripts/reg-migration-plan.php";
    if (!preg_match("/^[a-f0-9]{40}$/D",$argv[1])) exit(1);
    echo "<?php declare(strict_types=1); const EXPECTED_SHA=",var_export($argv[1],true),"; const REVIEWED_PLAN=",var_export(migrationPlan(getcwd()),true),";",PHP_EOL;
    foreach (["reg-migration-journal","reg-installed-preview","reg-installed-run"] as $name) {
        $code=file_get_contents("scripts/".$name.".php");
        if (!$code) exit(1);
        echo preg_replace("~^<\\?php\\s*(declare\\(strict_types=1\\);)?~","",$code),PHP_EOL;
    }' "$2" > "$tmp/preview.php"
  php -l "$tmp/preview.php" >&2
  source_file="$tmp/preview.php"
fi
ssh -F /dev/null -T -p "$port" -i "$tmp/key" -o IdentitiesOnly=yes -o BatchMode=yes -o StrictHostKeyChecking=yes -o UserKnownHostsFile="$tmp/known_hosts" -o GlobalKnownHostsFile=/dev/null -o ConnectTimeout=15 "$MVD_SSH_USER@$MVD_SSH_HOST" 'cd "$HOME/myvocaldiary-private/preview" && /opt/php/8.4/bin/php' < "$source_file"
