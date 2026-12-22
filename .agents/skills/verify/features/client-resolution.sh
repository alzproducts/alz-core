#!/usr/bin/env bash
# The client-resolution.md journey: resolves every client in the run's app container with blank vendor credentials.
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
VERIFY="$HERE/../verify"

if [ "$#" -ne 2 ] || [ "$1" != --evidence ]; then
    echo 'Usage (cwd = the repo checkout): .agents/skills/verify/features/client-resolution.sh --evidence <dir>' >&2
    exit 64
fi

# Laravel then reads the variables below instead of the config the entrypoint cached. The blank URLs drop the run's own
# vendor fakes, so a client that builds holds its production default, as it would on a developer's machine.
blank=(APP_CONFIG_CACHE=/tmp/client-resolution-no-config.php SHOPWIRED_BASE_URL= LINNWORKS_AUTH_URL=)
while read -r key kind dummy; do
    case $key in '' | '#'*) continue ;; esac
    [ "$kind" = setting ] || dummy=''
    blank+=("$key=$dummy")
done <"$HERE/vendor-settings.txt"

"$VERIFY" exec --evidence "$2" app -- sh -c 'cat >/tmp/client-resolution.php' <"$HERE/client-resolution.php"
"$VERIFY" exec --evidence "$2" app -- env "${blank[@]}" php /tmp/client-resolution.php
