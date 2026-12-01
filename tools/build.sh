#!/bin/sh
# Full build of the plugin from the sources:
#
#   1. Unit tests + lint   (tools/check.sh: PHPUnit on PHP 8.2, 8.4 and 8.5)
#   2. Static analysis     (tools/phpstan.sh: PHPStan against the GLPI 11.0.13 and 12.0.2 source)
#   3. Packaging           (tools/package.sh -> dist/ldappwdreminder-<version>.zip)
#   4. Optional e2e        (tests/e2e/run.sh, on the zip, with GLPI 11 and 12 + Samba AD)
#
#   tools/build.sh                    # 1 + 2 + 3   (default)
#   tools/build.sh --e2e              # 1 + 2 + 3 + 4
#   tools/build.sh --skip-tests       # without step 1
#   tools/build.sh --skip-analysis    # without step 2
#   tools/build.sh --versions "8.2"   # PHP version(s) for the unit tests
#
# Container engine: CONTAINER_ENGINE (docker by default; see tools/lib.sh).
# It stops at the first step that fails: nothing is packaged with red tests or analysis.
set -eu

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
E2E=0
TESTS=1
ANALYSIS=1
VERSIONS=""

while [ $# -gt 0 ]; do
    case "$1" in
        --e2e)            E2E=1 ;;
        --skip-tests)     TESTS=0 ;;
        --skip-analysis)  ANALYSIS=0 ;;
        --versions)       shift; VERSIONS="$1" ;;
        -h|--help)        sed -n '2,16p' "$0"; exit 0 ;;
        *)                echo "Unknown option: $1" >&2; exit 2 ;;
    esac
    shift
done

if [ "$TESTS" -eq 1 ]; then
    echo "### 1/4 Unit tests"
    # shellcheck disable=SC2086
    "$ROOT/tools/check.sh" $VERSIONS
else
    echo "### 1/4 Unit tests: skipped (--skip-tests)"
fi

if [ "$ANALYSIS" -eq 1 ]; then
    echo; echo "### 2/4 Static analysis"
    "$ROOT/tools/phpstan.sh"
else
    echo; echo "### 2/4 Static analysis: skipped (--skip-analysis)"
fi

echo; echo "### 3/4 Packaging"
"$ROOT/tools/package.sh"
ZIP="$(ls "$ROOT"/dist/ldappwdreminder-*.zip | head -1)"

if [ "$E2E" -eq 1 ]; then
    echo; echo "### 4/4 E2E on $ZIP"
    ZIP="$ZIP" "$ROOT/tests/e2e/run.sh"
else
    echo; echo "### 4/4 E2E: skipped (use --e2e)"
fi

echo; echo "Build finished: $ZIP"
