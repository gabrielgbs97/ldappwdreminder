#!/bin/sh
# Construcción completa del plugin a partir de las fuentes:
#
#   1. Tests unitarios + lint   (tools/check.sh: PHPUnit en PHP 8.2, 8.4 y 8.5)
#   2. Análisis estático        (tools/phpstan.sh: PHPStan contra el código de GLPI 11.0.13 y 12.0.2)
#   3. Empaquetado              (tools/package.sh -> dist/ldappwdreminder-<versión>.zip)
#   4. E2E opcional             (tests/e2e/run.sh, sobre el zip, con GLPI 11 y 12 + Samba AD)
#
#   tools/build.sh                    # 1 + 2 + 3   (por defecto)
#   tools/build.sh --e2e              # 1 + 2 + 3 + 4
#   tools/build.sh --skip-tests       # sin el paso 1
#   tools/build.sh --skip-analysis    # sin el paso 2
#   tools/build.sh --versions "8.2"   # PHP a usar en los tests unitarios
#
# Motor de contenedores: CONTAINER_ENGINE (por defecto docker; ver tools/lib.sh).
# Se detiene en el primer paso que falle: no se empaqueta con tests o análisis en rojo.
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
        -h|--help)        sed -n '2,17p' "$0"; exit 0 ;;
        *)                echo "Opción desconocida: $1" >&2; exit 2 ;;
    esac
    shift
done

if [ "$TESTS" -eq 1 ]; then
    echo "### 1/4 Tests unitarios"
    # shellcheck disable=SC2086
    "$ROOT/tools/check.sh" $VERSIONS
else
    echo "### 1/4 Tests unitarios: omitidos (--skip-tests)"
fi

if [ "$ANALYSIS" -eq 1 ]; then
    echo; echo "### 2/4 Análisis estático"
    "$ROOT/tools/phpstan.sh"
else
    echo; echo "### 2/4 Análisis estático: omitido (--skip-analysis)"
fi

echo; echo "### 3/4 Empaquetado"
"$ROOT/tools/package.sh"
ZIP="$(ls "$ROOT"/dist/ldappwdreminder-*.zip | head -1)"

if [ "$E2E" -eq 1 ]; then
    echo; echo "### 4/4 E2E sobre $ZIP"
    ZIP="$ZIP" "$ROOT/tests/e2e/run.sh"
else
    echo; echo "### 4/4 E2E: omitido (use --e2e)"
fi

echo; echo "Construcción terminada: $ZIP"
