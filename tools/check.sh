#!/bin/sh
# Lint (php -l) y tests unitarios (PHPUnit) en PHP 8.2, 8.4 y 8.5 con un motor de contenedores.
#
#   tools/check.sh            # las tres versiones
#   tools/check.sh 8.2        # una sola
#
# Descarga antes PHPUnit si hace falta (tools/fetch-tools.sh): sin Composer, como PHAR.
# Motor: CONTAINER_ENGINE (por defecto docker; ver tools/lib.sh).
set -eu

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
. "$ROOT/tools/lib.sh"
VERSIONS="${*:-8.2 8.4 8.5}"

"$ROOT/tools/fetch-tools.sh"

for v in $VERSIONS; do
    echo "=== PHP $v"
    # El repo se monta en solo lectura: la caché de PHPUnit va a /tmp.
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
