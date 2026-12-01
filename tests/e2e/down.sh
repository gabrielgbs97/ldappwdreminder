#!/bin/sh
# Borra el entorno de pruebas (contenedores y red). No toca nada fuera de él.
. "$(cd "$(dirname "$0")/../.." && pwd)/tools/lib.sh"
for c in ldappwd-glpi11 ldappwd-glpi12 ldappwd-ad ldappwd-db; do
    ctr rm -f "$c" >/dev/null 2>&1 || true
done
ctr network rm ldappwd-e2e >/dev/null 2>&1 || true
echo "Entorno eliminado."
