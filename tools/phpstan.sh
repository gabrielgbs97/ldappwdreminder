#!/bin/sh
# Static analysis (PHPStan) of the plugin against the real GLPI source code.
#
#   tools/phpstan.sh            # against GLPI 11.0.13 and 12.0.2
#   tools/phpstan.sh 12         # against 12 only
#
# Downloads the src/ of each GLPI version into .cache/ (once) and analyses against it. The plugin is
# valid only if it passes against BOTH versions.
# Engine: CONTAINER_ENGINE (docker by default; see tools/lib.sh).
set -eu

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
. "$ROOT/tools/lib.sh"

# major -> exact version (the same ones the e2e uses)
version_of() {
    case "$1" in
        11) echo 11.0.13 ;;
        12) echo 12.0.2 ;;
        *)  echo "Unsupported GLPI version: $1 (use 11 or 12)" >&2; exit 2 ;;
    esac
}

fetch_glpi() { # version
    dest="$ROOT/.cache/glpi-$1"
    [ -d "$dest/src" ] && return 0
    echo "== Downloading the GLPI $1 source (src/ only)"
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
    echo "=== PHPStan against GLPI $version"
    ctr run --rm \
        -v "$ROOT":/app:ro -v "$ROOT/.cache/glpi-$version/src":/glpi-src:ro -w /app \
        -e GLPI_SRC=/glpi-src \
        docker.io/library/php:8.4-cli \
        php .cache/tools/phpstan.phar analyse --no-progress --memory-limit=3G -c phpstan.neon || status=1
done
exit $status
