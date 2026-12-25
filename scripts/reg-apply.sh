#!/usr/bin/env bash
set -euo pipefail
umask 077
report="$1"
target="$2"
digest="$3"
[[ "$target" =~ ^[a-f0-9]{40}$ && "$digest" =~ ^[a-f0-9]{64}$ ]]
: "${MVD_SSH_HOST:?}" "${MVD_SSH_USER:?}" "${MVD_SSH_KEY:?}" "${MVD_SSH_KNOWN_HOSTS:?}"
port="${MVD_SSH_PORT:-22}"
[[ "$MVD_SSH_HOST" =~ ^[a-zA-Z0-9][a-zA-Z0-9.-]*$ ]]
[[ "$MVD_SSH_USER" == u3753675 ]]
[[ "$port" =~ ^[0-9]{1,5}$ ]]
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
printf '%s\n' "$MVD_SSH_KEY" > "$tmp/key"
printf '%s\n' "$MVD_SSH_KNOWN_HOSTS" > "$tmp/known_hosts"
(
  cd "$report"
  printf '%s  SHA256SUMS\n' "$digest" | sha256sum -c -
  sha256sum -c SHA256SUMS
)
remote='set -eu
umask 077
target=$1
digest=$2
home=$(cd "$HOME" && pwd -P)
test "$home" = /var/www/u3753675/data
private="$home/myvocaldiary-private"
test "$(stat -c %a "$private")" = 700
test ! -L "$private"
incoming=$(mktemp -d "$private/incoming-XXXXXXXX")
trap '\''rm -rf -- "$incoming"'\'' EXIT
mkdir "$incoming/report" "$incoming/source"
tar -xf - -C "$incoming/report"
cd "$incoming/report"
printf "%s  SHA256SUMS\n" "$digest" | sha256sum -c -
sha256sum -c SHA256SUMS
tar -xzf bundle.tar.gz -C "$incoming/source"
cd "$incoming/source"
/opt/php/8.4/bin/php scripts/reg-bootstrap-apply.php "$incoming/report" "$target" "$digest"'
tar -C "$report" -cf - release.json baseline.json SHA256SUMS bundle.tar.gz |
  ssh -F /dev/null -T -p "$port" -i "$tmp/key" -o IdentitiesOnly=yes -o BatchMode=yes -o StrictHostKeyChecking=yes -o UserKnownHostsFile="$tmp/known_hosts" -o GlobalKnownHostsFile=/dev/null -o ConnectTimeout=15 "$MVD_SSH_USER@$MVD_SSH_HOST" "bash -c $(printf '%q' "$remote") -- $target $digest"
