#!/usr/bin/env bash
# Configure the local Docker shop for the browser suite. Usage:
#   ./setup-shop.sh mode=token|manual [sandbox=1|0] [country=170|none] [limit=1] [csp=off|strict] [cspscript=<hosts>] [cspstyle=<hosts>]
# See tests/browser/README.md. Needs the compose project "vm-parcellocker-test" to be running.
set -euo pipefail
CONTAINER="${VM_CONTAINER:-vm-parcellocker-test-web-1}"
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
docker exec -i -u www-data "$CONTAINER" php -- "$@" < "$DIR/setup-shop.php"
