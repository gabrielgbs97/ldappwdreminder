#!/bin/sh
# Descarga PHPUnit y PHPStan como PHARs a .cache/tools/, sin Composer.
#
#   tools/fetch-tools.sh            # descarga lo que falte
#   tools/fetch-tools.sh --update   # vuelve a descargar PHPUnit (para tomar una 11.5.x más nueva)
#
# - PHPUnit: serie 11.5 FLOTANTE. phar.phpunit.de/phpunit-11.5.phar apunta siempre a la última 11.5.x
#   (hoy la 11.5.58; cuando salga la 11.5.59 se usará sola en una caché nueva o con --update). Por
#   ser flotante NO tiene hash fijado; la versión resuelta se guarda en .cache/tools/phpunit.version.
# - PHPStan: versión y SHA-256 FIJADOS (los hashes se fijaron a partir de la primera descarga, sin
#   contrastarlos con una firma independiente). Para actualizarlo, cambiar versión y hash aquí.
set -eu

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DIR="$ROOT/.cache/tools"

PHPUNIT_SERIES=11.5
PHPUNIT_URL="https://phar.phpunit.de/phpunit-$PHPUNIT_SERIES.phar"

PHPSTAN_VERSION=2.3.7
PHPSTAN_URL="https://github.com/phpstan/phpstan/releases/download/$PHPSTAN_VERSION/phpstan.phar"
PHPSTAN_SHA256=87fa9aa451bb9b61d7c65d40ec7d14d5bab67e3ad74ce75a09b3140d6f22631a

sha256() {
    if command -v sha256sum >/dev/null 2>&1; then
        sha256sum "$1" | cut -d' ' -f1
    else
        shasum -a 256 "$1" | cut -d' ' -f1
    fi
}

fetch() { # nombre url sha256
    file="$DIR/$1.phar"
    if [ -f "$file" ] && [ "$(sha256 "$file")" = "$3" ]; then
        return 0
    fi
    echo "== Descargando $1"
    mkdir -p "$DIR"
    curl -fsSL -o "$file.tmp" "$2"
    got="$(sha256 "$file.tmp")"
    if [ "$got" != "$3" ]; then
        rm -f "$file.tmp"
        echo "ERROR: el hash de $1 no coincide con el fijado en tools/fetch-tools.sh" >&2
        echo "  esperado: $3" >&2
        echo "  obtenido: $got" >&2
        exit 1
    fi
    mv "$file.tmp" "$file"
}

fetch_phpunit() {
    file="$DIR/phpunit.phar"
    if [ "${1:-}" != "--update" ] && [ -f "$file" ]; then
        return 0
    fi
    mkdir -p "$DIR"
    # El redirect revela la versión concreta (…/phpunit-11.5.58.phar).
    resolved="$(curl -fsSIL -o /dev/null -w '%{url_effective}' "$PHPUNIT_URL")"
    version="$(basename "$resolved" .phar | sed 's/^phpunit-//')"
    echo "== Descargando PHPUnit $version (serie $PHPUNIT_SERIES)"
    curl -fsSL -o "$file.tmp" "$resolved"
    mv "$file.tmp" "$file"
    echo "$version" > "$DIR/phpunit.version"
}

fetch_phpunit "${1:-}"
fetch phpstan "$PHPSTAN_URL" "$PHPSTAN_SHA256"
