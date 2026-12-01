#!/bin/sh
# Después de up.sh: crea las cuentas en el AD, el directorio LDAP en cada GLPI, importa los usuarios,
# crea la cuenta que solo existe en AD e instala/activa el plugin. Idempotente salvo el seed de AD.
set -eu

HERE="$(cd "$(dirname "$0")" && pwd)"
. "$HERE/../../tools/lib.sh"
P=/opt/e2e

echo "== Esperando a Samba AD"
i=0
# OJO: "domain level show" lee sam.ldb directamente y responde ANTES de que la imagen termine su
# inicio. Tras aprovisionar, la imagen ejecuta "passwordsettings set --max-pwd-age=0" (NOCOMPLEXITY) y
# solo después arranca el servidor: sembrar antes de eso hace que esa orden pise nuestra política.
# "domain info 127.0.0.1" consulta al servidor ya levantado.
until ctr exec ldappwd-ad samba-tool domain info 127.0.0.1 >/dev/null 2>&1; do
    i=$((i + 1)); [ "$i" -gt 60 ] && { echo "Samba no responde"; exit 1; }
    sleep 5
done

echo "== Cuentas de prueba en el AD"
"$HERE/seed-ad.sh"

for major in 11 12; do
    c="ldappwd-glpi$major"
    port=$((8000 + major))
    echo "== GLPI $major"

    # La imagen instala GLPI y solo entonces arranca Apache: la página de login responde cuando está listo.
    i=0
    until [ "$(curl -s -o /dev/null -w '%{http_code}' "http://localhost:$port/" 2>/dev/null)" = "200" ]; do
        i=$((i + 1)); [ "$i" -gt 60 ] && { echo "GLPI $major no responde en el puerto $port" >&2; exit 1; }
        sleep 5
    done

    ctr exec "$c" php "$P/boot.php" "$P/setup-ldap.php"

    # La importación puede fallar justo después de arrancar el AD: se reintenta y se muestra el error.
    n=0
    until out="$(ctr exec "$c" /var/www/glpi/bin/console ldap:synchronize_users --only-create-new --ldap-server-id=1 --no-interaction 2>&1)"; do
        n=$((n + 1))
        echo "   importación LDAP, intento $n falló:" >&2; echo "$out" | tail -5 >&2
        [ "$n" -ge 5 ] && exit 1
        sleep 10
    done
    echo "   usuarios importados"
done

"$HERE/seed-ad.sh" late

for major in 11 12; do
    c="ldappwd-glpi$major"
    ctr exec "$c" /var/www/glpi/bin/console plugin:install ldappwdreminder --username=glpi --no-interaction
    ctr exec "$c" /var/www/glpi/bin/console plugin:activate ldappwdreminder --no-interaction
done

cat <<MSG

Listo. Ejecutar la tarea a mano (simulación, que es el valor por defecto):
  $CONTAINER_ENGINE exec ldappwd-glpi12 php /var/www/glpi/front/cron.php --force ldapUserPwdExpiresReminder
y leer su log en Configurar > Acciones automáticas, o en la tabla glpi_crontasklogs.

Para probar el envío real: $CONTAINER_ENGINE exec ldappwd-glpi12 php $P/boot.php $P/enable-send.php
Login web: usuario glpi / contraseña glpi, eligiendo "Base de datos interna de GLPI" como origen.
MSG
