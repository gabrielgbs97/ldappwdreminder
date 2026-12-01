#!/bin/sh
# Empaqueta el plugin en dist/ldappwdreminder-<versión>.zip
#
# El zip contiene SOLO lo que GLPI necesita en plugins/ldappwdreminder/ (carpeta raíz con ese nombre):
#   setup.php hook.php src/ front/ locales/ README.md docs/
# Se excluyen tests/, tools/, dist/ y todo lo de git. Los .mo se compilan desde los .po durante el
# empaquetado (requiere msgfmt; si no está, se usan los .mo ya versionados y se avisa).
#
# El zip es reproducible: fechas fijas y orden de ficheros estable.
set -eu

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DIST="$ROOT/dist"
NAME=ldappwdreminder

VERSION="$(sed -n "s/^define('LDAPPWDREMINDER_VERSION', '\(.*\)');.*/\1/p" "$ROOT/setup.php")"
[ -n "$VERSION" ] || { echo "No se pudo leer LDAPPWDREMINDER_VERSION de setup.php" >&2; exit 1; }

STAGE="$DIST/stage/$NAME"
ZIP="$DIST/$NAME-$VERSION.zip"

rm -rf "$DIST/stage" "$ZIP" "$ZIP.sha256"
mkdir -p "$STAGE/locales"

cp "$ROOT/setup.php" "$ROOT/hook.php" "$ROOT/README.md" "$STAGE/"
cp -R "$ROOT/src" "$ROOT/front" "$ROOT/docs" "$STAGE/"
cp "$ROOT"/locales/*.po "$ROOT"/locales/*.pot "$STAGE/locales/"

if command -v msgfmt >/dev/null 2>&1; then
    for po in "$ROOT"/locales/*.po; do
        msgfmt --check-format -o "$STAGE/locales/$(basename "${po%.po}").mo" "$po" 2>/dev/null
    done
else
    echo "AVISO: msgfmt no está instalado; se usan los .mo versionados (pueden estar desfasados)." >&2
    cp "$ROOT"/locales/*.mo "$STAGE/locales/"
fi

# Fechas fijas y orden estable => mismo zip para el mismo contenido.
find "$DIST/stage" -exec touch -t 202001010000 {} +
(cd "$DIST/stage" && find "$NAME" -type f | LC_ALL=C sort | zip -X -q "$ZIP" -@)

# --- Verificación del zip ---------------------------------------------------------------------------
LIST="$(unzip -Z1 "$ZIP")"
fail() { echo "ERROR en el paquete: $1" >&2; exit 1; }

echo "$LIST" | grep -qv "^$NAME/" && fail "hay ficheros fuera de la carpeta $NAME/"
for must in setup.php hook.php src/ReminderTask.php src/Installer.php front/config.php locales/ca_ES.mo locales/es_ES.mo README.md; do
    echo "$LIST" | grep -qx "$NAME/$must" || fail "falta $must"
done
for forbidden in "$NAME/tests/" "$NAME/tools/" "$NAME/dist/" "$NAME/vendor/" "$NAME/.cache/" "$NAME/.git" \
    "$NAME/composer." "$NAME/phpstan.neon" "$NAME/phpunit.xml" "$NAME/Makefile"; do
    echo "$LIST" | grep -q "^$forbidden" && fail "no debería contener $forbidden"
done

( cd "$DIST" && shasum -a 256 "$(basename "$ZIP")" > "$(basename "$ZIP").sha256" )
rm -rf "$DIST/stage"

echo "Paquete: $ZIP"
echo "  $(echo "$LIST" | wc -l | tr -d ' ') ficheros, $(du -h "$ZIP" | cut -f1)"
echo "  $(cut -d' ' -f1 "$ZIP.sha256")"
