#!/bin/sh
# Removes the test environment (containers and network). It touches nothing outside it.
. "$(cd "$(dirname "$0")/../.." && pwd)/tools/lib.sh"
for c in ldappwd-glpi11 ldappwd-glpi12 ldappwd-ad ldappwd-db; do
    ctr rm -f "$c" >/dev/null 2>&1 || true
done
ctr network rm ldappwd-e2e >/dev/null 2>&1 || true
echo "Environment removed."
