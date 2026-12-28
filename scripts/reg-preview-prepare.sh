#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${MVD_SSH_HOST:?}" "${MVD_SSH_USER:?}" "${MVD_SSH_KEY:?}" "${MVD_SSH_KNOWN_HOSTS:?}" "${GITHUB_SHA:?}"
[[ "$MVD_SSH_USER" == u3753675 ]]
[[ "$GITHUB_SHA" =~ ^[a-f0-9]{40}$ ]]
port="${MVD_SSH_PORT:-22}"
[[ "$port" =~ ^[0-9]{1,5}$ ]]
test -f vendor/autoload.php
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
printf '%s\n' "$MVD_SSH_KEY" > "$tmp/key"
printf '%s\n' "$MVD_SSH_KNOWN_HOSTS" > "$tmp/known_hosts"
tar -czf "$tmp/vendor.tar.gz" vendor src/php
remote_tmp="/tmp/mvd-preview-vendor-$GITHUB_SHA.tar.gz"
ssh_opts=(-F /dev/null -p "$port" -i "$tmp/key" -o IdentitiesOnly=yes -o BatchMode=yes -o StrictHostKeyChecking=yes -o UserKnownHostsFile="$tmp/known_hosts" -o GlobalKnownHostsFile=/dev/null -o ConnectTimeout=15)
scp -F /dev/null -P "$port" -i "$tmp/key" -o IdentitiesOnly=yes -o BatchMode=yes -o StrictHostKeyChecking=yes -o UserKnownHostsFile="$tmp/known_hosts" -o GlobalKnownHostsFile=/dev/null "$tmp/vendor.tar.gz" "$MVD_SSH_USER@$MVD_SSH_HOST:$remote_tmp"
ssh "${ssh_opts[@]}" "$MVD_SSH_USER@$MVD_SSH_HOST" "set -euo pipefail; remote_tmp=/tmp/mvd-preview-vendor-$GITHUB_SHA.tar.gz; private=/var/www/u3753675/data/myvocaldiary-private; test \"\$(realpath \"\$private\")\" = \"\$private\"; test ! -L \"\$private/preview\"; if test -e \"\$private/preview\"; then test -d \"\$private/preview\"; else install -d -m 700 \"\$private/preview\"; fi; test \"\$(stat -c %a \"\$private\")\" = 700; test ! -L \"\$private/preview/vendor\"; if test -e \"\$private/preview/vendor\"; then test -d \"\$private/preview/vendor\"; else install -d -m 700 \"\$private/preview/vendor\"; fi; listing=\"\$remote_tmp.list\"; trap 'rm -f \"\$remote_tmp\" \"\$listing\"' EXIT; tar -tzf \"\$remote_tmp\" > \"\$listing\"; grep -Fqx 'vendor/autoload.php' \"\$listing\"; grep -Fqx 'src/php/Database.php' \"\$listing\"; tar -xzf \"$remote_tmp\" -C \"\$private/preview\" --no-same-owner; test -f \"\$private/preview/vendor/autoload.php\"; test -f \"\$private/preview/src/php/Database.php\"; chmod 700 \"\$private/preview\"; echo PREVIEW_RUNTIME_READY"
