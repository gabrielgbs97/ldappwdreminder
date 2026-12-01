#!/bin/sh
# Descarga PHPUnit y PHPStan como PHARs a .cache/tools/, sin Composer. Versión fija y SHA-256 fijado:
# si el fichero cacheado no coincide, se vuelve a descargar; si lo descargado no coincide, falla.
#
#   tools/fetch-tools.sh
#
# Para actualizar una herramienta: cambiar versión y hash aquí. Los hashes actuales se fijaron a partir
# de la primera descarga (confianza en el primer uso): no se contrastaron con una firma independiente.
set -eu

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DIR="$ROOT/.cache/tools"

PHPUNIT_VERSION=11.5.58
PHPUNIT_URL="https://phar.phpunit.de/phpunit-$PHPUNIT_VERSION.phar"
PHPUNIT_SHA256=9d488cd5e62b8eea20dd50ea1e2b65ff6e3837183922f152c7264407f82c368e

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

fetch phpunit "$PHPUNIT_URL" "$PHPUNIT_SHA256"
fetch phpstan "$PHPSTAN_URL" "$PHPSTAN_SHA256"
