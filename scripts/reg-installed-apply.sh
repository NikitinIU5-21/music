#!/usr/bin/env bash
set -euo pipefail
umask 077
report="$1"; target="$2"; baseline="$3"; digest="$4"; migration="${5:-false}"
[[ "$migration" == true || "$migration" == false ]]
[[ "$target" =~ ^[a-f0-9]{40}$ && "$baseline" =~ ^[a-f0-9]{40}$ && "$target" != "$baseline" && "$digest" =~ ^[a-f0-9]{64}$ ]]
: "${MVD_SSH_HOST:?}" "${MVD_SSH_USER:?}" "${MVD_SSH_KEY:?}" "${MVD_SSH_KNOWN_HOSTS:?}"
port="${MVD_SSH_PORT:-22}"
[[ "$MVD_SSH_HOST" =~ ^[a-zA-Z0-9][a-zA-Z0-9.-]*$ && "$MVD_SSH_USER" == u3753675 && "$port" =~ ^[0-9]{1,5}$ ]]
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
printf '%s\n' "$MVD_SSH_KEY" > "$tmp/key"
printf '%s\n' "$MVD_SSH_KNOWN_HOSTS" > "$tmp/known_hosts"
mkdir "$tmp/transfer" "$tmp/transfer/report" "$tmp/transfer/control"
for n in release.json baseline.json SHA256SUMS bundle.tar.gz; do cp "$report/$n" "$tmp/transfer/report/$n"; done
# Control code is from reviewed main, never executable code extracted from the older candidate.
for n in installed-apply installed-migration installed-publish stage-release release-plan migration-plan migration-journal deployment-lock installed-preview bootstrap-publish bootstrap-legal public-entrypoints backup; do
  cp "scripts/reg-$n.php" "$tmp/transfer/control/"
done
remote='set -eu
umask 077
target=$1; baseline=$2; digest=$3; migration=$4
home=$(cd "$HOME" && pwd -P)
test "$home" = /var/www/u3753675/data
private="$home/myvocaldiary-private"
test "$(stat -c %a "$private")" = 700
test ! -L "$private"
incoming=$(mktemp -d "$private/incoming-installed-XXXXXXXX")
trap '\''rm -rf -- "$incoming"'\'' EXIT
tar -xf - -C "$incoming"
mkdir "$incoming/source"
cd "$incoming/report"
printf "%s  SHA256SUMS\n" "$digest" | sha256sum -c -
sha256sum -c SHA256SUMS
tar -xzf bundle.tar.gz -C "$incoming/source"
/opt/php/8.4/bin/php "$incoming/control/reg-installed-apply.php" "$incoming/report" "$incoming/source" "$target" "$baseline" "$digest" "$migration"'
tar -C "$tmp/transfer" -cf - report control |
  ssh -F /dev/null -T -p "$port" -i "$tmp/key" -o IdentitiesOnly=yes -o BatchMode=yes -o StrictHostKeyChecking=yes -o UserKnownHostsFile="$tmp/known_hosts" -o GlobalKnownHostsFile=/dev/null -o ConnectTimeout=15 "$MVD_SSH_USER@$MVD_SSH_HOST" "bash -c $(printf '%q' "$remote") -- $target $baseline $digest $migration"
