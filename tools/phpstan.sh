#!/bin/sh
# Análisis estático (PHPStan) del plugin contra el código fuente real de GLPI.
#
#   tools/phpstan.sh            # contra GLPI 11.0.13 y 12.0.2
#   tools/phpstan.sh 12         # solo contra la 12
#
# Descarga el src/ de cada versión de GLPI a .cache/ (una sola vez) y analiza con él. El plugin es
# válido solo si pasa contra AMBAS versiones.
# Motor: CONTAINER_ENGINE (por defecto docker; ver tools/lib.sh).
set -eu

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
. "$ROOT/tools/lib.sh"

# mayor -> versión exacta (las mismas que usa el e2e)
version_of() {
    case "$1" in
        11) echo 11.0.13 ;;
        12) echo 12.0.2 ;;
        *)  echo "Versión de GLPI no soportada: $1 (use 11 o 12)" >&2; exit 2 ;;
    esac
}

fetch_glpi() { # versión
    dest="$ROOT/.cache/glpi-$1"
    [ -d "$dest/src" ] && return 0
    echo "== Descargando el código de GLPI $1 (solo src/)"
    tmp="$ROOT/.cache/tmp-$1"
    rm -rf "$tmp"; mkdir -p "$tmp" "$dest"
    curl -fsSL -o "$tmp/glpi.tgz" "https://github.com/glpi-project/glpi/archive/refs/tags/$1.tar.gz"
    tar -xzf "$tmp/glpi.tgz" -C "$tmp"
    mv "$tmp/glpi-$1/src" "$dest/src"
    rm -rf "$tmp"
}

"$ROOT/tools/fetch-tools.sh"

TARGETS="${*:-11 12}"
status=0
for major in $TARGETS; do
    version="$(version_of "$major")"
    fetch_glpi "$version"
    echo "=== PHPStan contra GLPI $version"
    ctr run --rm \
        -v "$ROOT":/app:ro -v "$ROOT/.cache/glpi-$version/src":/glpi-src:ro -w /app \
        -e GLPI_SRC=/glpi-src \
        docker.io/library/php:8.4-cli \
        php .cache/tools/phpstan.phar analyse --no-progress --memory-limit=3G -c phpstan.neon || status=1
done
exit $status
