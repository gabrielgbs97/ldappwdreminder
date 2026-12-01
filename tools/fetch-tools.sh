#!/bin/sh
# Downloads PHPUnit and PHPStan as PHARs into .cache/tools/, without Composer.
#
#   tools/fetch-tools.sh            # downloads whatever is missing
#   tools/fetch-tools.sh --update   # downloads PHPUnit again (to pick up a newer 11.5.x)
#
# - PHPUnit: FLOATING 11.5 series. phar.phpunit.de/phpunit-11.5.phar always points to the latest
#   11.5.x (11.5.58 today; when 11.5.59 comes out it is picked up on a fresh cache or with --update).
#   Being floating it has NO pinned hash; the resolved version is kept in .cache/tools/phpunit.version.
# - PHPStan: version and SHA-256 PINNED (the hashes were pinned from the first download, without
#   checking them against an independent signature). To update it, change the version and hash here.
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

fetch() { # name url sha256
    file="$DIR/$1.phar"
    if [ -f "$file" ] && [ "$(sha256 "$file")" = "$3" ]; then
        return 0
    fi
    echo "== Downloading $1"
    mkdir -p "$DIR"
    curl -fsSL -o "$file.tmp" "$2"
    got="$(sha256 "$file.tmp")"
    if [ "$got" != "$3" ]; then
        rm -f "$file.tmp"
        echo "ERROR: the hash of $1 does not match the one pinned in tools/fetch-tools.sh" >&2
        echo "  expected: $3" >&2
        echo "  got:      $got" >&2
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
    # The redirect reveals the exact version (.../phpunit-11.5.58.phar).
    resolved="$(curl -fsSIL -o /dev/null -w '%{url_effective}' "$PHPUNIT_URL")"
    version="$(basename "$resolved" .phar | sed 's/^phpunit-//')"
    echo "== Downloading PHPUnit $version ($PHPUNIT_SERIES series)"
    curl -fsSL -o "$file.tmp" "$resolved"
    mv "$file.tmp" "$file"
    echo "$version" > "$DIR/phpunit.version"
}

fetch_phpunit "${1:-}"
fetch phpstan "$PHPSTAN_URL" "$PHPSTAN_SHA256"
