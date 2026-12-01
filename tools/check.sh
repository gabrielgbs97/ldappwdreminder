#!/bin/sh
# Lint (php -l) and unit tests (PHPUnit) on PHP 8.2, 8.4 and 8.5 with a container engine.
#
#   tools/check.sh            # the three versions
#   tools/check.sh 8.2        # just one
#
# Downloads PHPUnit first if needed (tools/fetch-tools.sh): no Composer, as a PHAR.
# Engine: CONTAINER_ENGINE (docker by default; see tools/lib.sh).
set -eu

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
. "$ROOT/tools/lib.sh"
VERSIONS="${*:-8.2 8.4 8.5}"

"$ROOT/tools/fetch-tools.sh"

for v in $VERSIONS; do
    echo "=== PHP $v"
    # The repo is mounted read-only: the PHPUnit cache goes to /tmp.
    ctr run --rm -v "$ROOT":/app:ro -w /app "docker.io/library/php:$v-cli" sh -c '
        php -v | head -1
        status=0
        for f in $(find /app -name "*.php" -not -path "*/.git/*" -not -path "*/dist/*" -not -path "*/.cache/*"); do
            php -l "$f" | grep -v "^No syntax errors" && status=1
        done
        php -d error_reporting=-1 -d display_errors=1 \
            .cache/tools/phpunit.phar \
            --cache-directory /tmp/phpunit-cache --do-not-cache-result || status=1
        exit $status'
done
