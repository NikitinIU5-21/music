#!/usr/bin/env bash
set -euo pipefail
umask 077
case "${1:-preflight}" in
  preflight) source_file=scripts/reg-preflight.php ;;
  bootstrap-preview) source_file=scripts/reg-bootstrap-remote.php ;;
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
ssh -F /dev/null -T -p "$port" -i "$tmp/key" -o IdentitiesOnly=yes -o BatchMode=yes -o StrictHostKeyChecking=yes -o UserKnownHostsFile="$tmp/known_hosts" -o GlobalKnownHostsFile=/dev/null -o ConnectTimeout=15 "$MVD_SSH_USER@$MVD_SSH_HOST" 'cd "$HOME/myvocaldiary-private/preview" && /opt/php/8.4/bin/php' < "$source_file"
