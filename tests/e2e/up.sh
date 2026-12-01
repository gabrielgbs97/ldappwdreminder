#!/bin/sh
# End-to-end test environment (tests ONLY, never production):
#   - MariaDB 11.8.x with two databases (glpi11, glpi12)
#   - Samba AD DC (domain TEST.LOCAL, LDAP without TLS) with test accounts, PINNED by SHA-256 digest
#   - Official GLPI images 11.0.13 (port 8011) and 12.0.2 (port 8012), with $PLUGIN_DIR mounted as the
#     plugin at /var/www/glpi/plugins/ldappwdreminder and tests/e2e at /opt/e2e
#
# Engine: CONTAINER_ENGINE (docker by default; see tools/lib.sh).
set -eu

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
. "$ROOT/tools/lib.sh"
# Folder mounted as plugins/ldappwdreminder. The repo by default; tests/e2e/run.sh passes the
# contents of the packaged zip to test the real artifact.
PLUGIN_DIR="${PLUGIN_DIR:-$ROOT}"
NET=ldappwd-e2e
# MariaDB 11.8 series: the tag floats across the 11.8.x patch releases.
DB_IMAGE=docker.io/library/mariadb:11.8
# Samba pinned by digest (not by tag) so the environment is reproducible.
SAMBA_IMAGE=docker.io/nowsci/samba-domain@sha256:dc147d93baa6395bf84b6905c0638f27e05783b538bbafa786b37ce965729e2a
GLPI11=ghcr.io/glpi-project/glpi:11.0.13
GLPI12=ghcr.io/glpi-project/glpi:12.0.2

ctr network create "$NET" >/dev/null 2>&1 || true

ctr run -d --name ldappwd-db --network "$NET" \
    -e MARIADB_ROOT_PASSWORD=root \
    -v "$ROOT/tests/e2e/init-db.sql":/docker-entrypoint-initdb.d/init.sql:ro \
    "$DB_IMAGE" >/dev/null

ctr run -d --name ldappwd-ad --network "$NET" --hostname dc1 --privileged \
    -e DOMAIN=TEST.LOCAL -e 'DOMAINPASS=Passw0rd!2026' \
    -e NOCOMPLEXITY=true -e INSECURELDAP=true \
    "$SAMBA_IMAGE" >/dev/null

for spec in "11:$GLPI11:8011" "12:$GLPI12:8012"; do
    major="${spec%%:*}"; rest="${spec#*:}"; image="${rest%:*}"; port="${rest##*:}"
    # The image tag contains ':', so the port is split off at the last ':'.
    ctr run -d --name "ldappwd-glpi$major" --network "$NET" -p "$port:80" \
        -e GLPI_DB_HOST=ldappwd-db -e GLPI_DB_PORT=3306 -e "GLPI_DB_NAME=glpi$major" \
        -e GLPI_DB_USER=glpi -e GLPI_DB_PASSWORD=glpi \
        -v "$PLUGIN_DIR":/var/www/glpi/plugins/ldappwdreminder:ro \
        -v "$ROOT/tests/e2e":/opt/e2e:ro \
        "$image" >/dev/null
done

echo "Started. GLPI 11: http://localhost:8011  GLPI 12: http://localhost:8012  (glpi / glpi)"
