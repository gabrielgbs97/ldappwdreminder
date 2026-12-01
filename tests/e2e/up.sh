#!/bin/sh
# Entorno de pruebas de extremo a extremo (SOLO pruebas, nunca producción):
#   - MariaDB 11.8.x con dos bases de datos (glpi11, glpi12), como el despliegue real (glpi-nix.pib.int)
#   - Samba AD DC (dominio TEST.LOCAL, LDAP sin TLS) con cuentas de prueba, FIJADO por digest SHA-256
#   - Imágenes oficiales GLPI 11.0.13 (puerto 8011) y 12.0.2 (puerto 8012), con $PLUGIN_DIR montado
#     como plugin en /var/www/glpi/plugins/ldappwdreminder y tests/e2e en /opt/e2e
#
# Motor: CONTAINER_ENGINE (por defecto docker; ver tools/lib.sh).
set -eu

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
. "$ROOT/tools/lib.sh"
# Carpeta que se monta como plugins/ldappwdreminder. Por defecto el repo; tests/e2e/run.sh pasa el
# contenido del zip empaquetado para probar el artefacto real.
PLUGIN_DIR="${PLUGIN_DIR:-$ROOT}"
NET=ldappwd-e2e
# Serie 11.8 de MariaDB: la etiqueta flota por los parches 11.8.x.
DB_IMAGE=docker.io/library/mariadb:11.8
# Samba fijado por digest (no por etiqueta) para que el entorno sea reproducible.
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
    # El tag de la imagen lleva ':', por eso se separa el puerto por el último ':'.
    ctr run -d --name "ldappwd-glpi$major" --network "$NET" -p "$port:80" \
        -e GLPI_DB_HOST=ldappwd-db -e GLPI_DB_PORT=3306 -e "GLPI_DB_NAME=glpi$major" \
        -e GLPI_DB_USER=glpi -e GLPI_DB_PASSWORD=glpi \
        -v "$PLUGIN_DIR":/var/www/glpi/plugins/ldappwdreminder:ro \
        -v "$ROOT/tests/e2e":/opt/e2e:ro \
        "$image" >/dev/null
done

echo "Arrancado. GLPI 11: http://localhost:8011  GLPI 12: http://localhost:8012  (glpi / glpi)"
