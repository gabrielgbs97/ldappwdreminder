#!/bin/sh
# Packages the plugin into dist/ldappwdreminder-<version>.zip
#
# The zip contains ONLY what GLPI needs in plugins/ldappwdreminder/ (root folder with that name):
#   setup.php hook.php logo.png src/ front/ locales/ README.md README.es.md CHANGELOG.md docs/
# logo.png sits in the root because that is where GLPI looks for it (Plugin/<key>/Logo). Left out:
# tests/, tools/, dist/, plugin.xml (the plugin directory descriptor, GLPI does not read it) and
# everything from git. The .mo files are compiled from the .po files while packaging.
#
# msgfmt, zip and unzip run in a container (tools/package.Dockerfile), so only the container engine
# is needed (CONTAINER_ENGINE; see tools/lib.sh).
#
# The zip is reproducible: fixed dates and a stable file order.
set -eu

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
. "$ROOT/tools/lib.sh"
DIST="$ROOT/dist"
NAME=ldappwdreminder

VERSION="$(sed -n "s/^define('LDAPPWDREMINDER_VERSION', '\(.*\)');.*/\1/p" "$ROOT/setup.php")"
[ -n "$VERSION" ] || { echo "Could not read LDAPPWDREMINDER_VERSION from setup.php" >&2; exit 1; }

fail() { echo "PACKAGE ERROR: $1" >&2; exit 1; }

# --- Version and root file consistency (before touching dist/) ---------------------------------------
grep -q "^## \[$VERSION\]" "$ROOT/CHANGELOG.md" \
    || fail "CHANGELOG.md has no '## [$VERSION]' entry (the version in setup.php)"
grep -q "<num>$VERSION</num>" "$ROOT/plugin.xml" \
    || fail "plugin.xml does not declare version $VERSION (<num>$VERSION</num>)"
file -b "$ROOT/logo.png" | grep -q '^PNG image' \
    || fail "logo.png is missing or is not a PNG (GLPI only loads logo.png, not the SVG)"
cmp -s "$ROOT/logo.png" "$ROOT/assets/logo/logo-512x512.png" \
    || fail "logo.png (root) is no longer identical to assets/logo/logo-512x512.png"

STAGE="$DIST/stage/$NAME"
ZIP="$DIST/$NAME-$VERSION.zip"

rm -rf "$DIST/stage" "$ZIP" "$ZIP.sha256"
mkdir -p "$STAGE/locales"

cp "$ROOT/setup.php" "$ROOT/hook.php" "$ROOT/logo.png" "$ROOT/README.md" "$ROOT/README.es.md" "$ROOT/CHANGELOG.md" "$STAGE/"
cp -R "$ROOT/src" "$ROOT/front" "$ROOT/docs" "$STAGE/"
cp "$ROOT"/locales/*.po "$ROOT"/locales/*.pot "$STAGE/locales/"

# Compiles the .mo files and builds the zip inside the container. dist/stage goes in read-only and the
# zip comes out on stdout, so the files in dist/ are created by the user and not by root. Dates are
# fixed inside the container (UTC), so the zip is the same on any machine.
pkg_image
ctr run --rm -v "$DIST/stage":/stage:ro "$PKG_IMAGE" sh -ec '
    cp -R /stage /work && cd /work
    for po in '"$NAME"'/locales/*.po; do msgfmt --check-format -o "${po%.po}.mo" "$po"; done
    find . -exec touch -t 202001010000 {} +
    find '"$NAME"' -type f | LC_ALL=C sort | zip -X -q - -@' > "$ZIP"

# --- Zip verification --------------------------------------------------------------------------------
LIST="$(ctr run --rm -v "$DIST":/dist:ro "$PKG_IMAGE" unzip -Z1 "/dist/$(basename "$ZIP")")"

echo "$LIST" | grep -qv "^$NAME/" && fail "there are files outside the $NAME/ folder"
for must in setup.php hook.php src/ReminderTask.php src/Installer.php front/config.php locales/ca_ES.mo locales/es_ES.mo locales/en_GB.mo locales/en_US.mo README.md README.es.md CHANGELOG.md logo.png; do
    echo "$LIST" | grep -qx "$NAME/$must" || fail "missing $must"
done
for forbidden in "$NAME/tests/" "$NAME/tools/" "$NAME/dist/" "$NAME/vendor/" "$NAME/.cache/" "$NAME/.git" \
    "$NAME/composer." "$NAME/phpstan.neon" "$NAME/phpunit.xml" "$NAME/Makefile" "$NAME/plugin.xml"; do
    echo "$LIST" | grep -q "^$forbidden" && fail "must not contain $forbidden"
done

( cd "$DIST" && shasum -a 256 "$(basename "$ZIP")" > "$(basename "$ZIP").sha256" )
rm -rf "$DIST/stage"

echo "Package: $ZIP"
echo "  $(echo "$LIST" | wc -l | tr -d ' ') files, $(du -h "$ZIP" | cut -f1)"
echo "  $(cut -d' ' -f1 "$ZIP.sha256")"
