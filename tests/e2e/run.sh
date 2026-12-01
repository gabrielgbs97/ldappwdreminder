#!/bin/sh
# Prueba de extremo a extremo AUTOMÁTICA del paquete (SOLO pruebas, nunca producción).
#
#   tests/e2e/run.sh                # empaqueta, levanta el entorno, comprueba, y lo elimina
#   KEEP=1 tests/e2e/run.sh         # no elimina el entorno al terminar (para inspeccionarlo)
#   ZIP=dist/otro.zip tests/e2e/run.sh   # probar un zip concreto en vez de empaquetar
#
# Prueba el ZIP extraído (no el árbol del repo) en las imágenes oficiales GLPI 11.0.13 y 12.0.2
# con un Samba AD DC. Sale con código 0 solo si todas las comprobaciones pasan.
#
# Motor: CONTAINER_ENGINE (por defecto docker; ver tools/lib.sh).
set -u

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
. "$ROOT/tools/lib.sh"
DIST="$ROOT/dist"
E2E="$ROOT/tests/e2e"
TASK=ldapUserPwdExpiresReminder

CHECKS=0
FAILS=0

# --- Utilidades -------------------------------------------------------------------------------------
check() { # nombre esperado obtenido
    CHECKS=$((CHECKS + 1))
    if [ "$2" = "$3" ]; then
        printf '  ok    %s\n' "$1"
    else
        FAILS=$((FAILS + 1))
        printf '  FALLA %s\n        esperado: %s\n        obtenido: %s\n' "$1" "$2" "$3"
    fi
}

sql()     { ctr exec ldappwd-db mariadb -uroot -proot --default-character-set=utf8mb4 "glpi$1" -N -e "$2" 2>/dev/null; }
console() { _m=$1; shift; ctr exec "ldappwd-glpi$_m" /var/www/glpi/bin/console "$@" --no-interaction 2>&1; }
boot()    { ctr exec "ldappwd-glpi$1" php /opt/e2e/boot.php "/opt/e2e/$2" 2>&1; }
run_cli() { ctr exec "ldappwd-glpi$1" php /var/www/glpi/front/cron.php --force "$TASK" >/dev/null 2>&1; }

task_id()  { sql "$1" "SELECT id FROM glpi_crontasks WHERE name='$TASK'"; }
reset_task() { # major [modo]
    sql "$1" "DELETE FROM glpi_crontasklogs WHERE crontasks_id=$(task_id "$1");
              UPDATE glpi_crontasks SET lastrun=NULL, state=1, mode=${2:-2} WHERE name='$TASK'"
}
summary() {
    sql "$1" "SELECT content FROM glpi_crontasklogs WHERE crontasks_id=$(task_id "$1") AND content LIKE '%leídos%' ORDER BY id DESC LIMIT 1"
}
has_log() { # major texto
    sql "$1" "SELECT COUNT(*) FROM glpi_crontasklogs WHERE crontasks_id=$(task_id "$1") AND content LIKE '$2%'"
}
queue_count() { sql "$1" "SELECT COUNT(*) FROM glpi_queuednotifications"; }

cleanup() {
    if [ "${KEEP:-0}" = "1" ]; then
        echo; echo "KEEP=1: el entorno sigue levantado (tests/e2e/down.sh para eliminarlo)."
    else
        echo; "$E2E/down.sh"
    fi
}

# --- Paquete y entorno ------------------------------------------------------------------------------
if [ -z "${ZIP:-}" ]; then
    "$ROOT/tools/package.sh" || exit 1
    ZIP="$(ls "$DIST"/ldappwdreminder-*.zip | head -1)"
fi
[ -f "$ZIP" ] || { echo "No existe el zip: $ZIP" >&2; exit 1; }

echo "== Probando $ZIP"
rm -rf "$DIST/e2e"; mkdir -p "$DIST/e2e"
unzip -q "$ZIP" -d "$DIST/e2e" || exit 1
[ -f "$DIST/e2e/ldappwdreminder/setup.php" ] || { echo "El zip no tiene ldappwdreminder/setup.php" >&2; exit 1; }

"$E2E/down.sh" >/dev/null 2>&1
trap cleanup EXIT
echo "== Levantando el entorno (la primera vez tarda por la descarga de imágenes)"
PLUGIN_DIR="$DIST/e2e/ldappwdreminder" "$E2E/up.sh" || exit 1
"$E2E/provision.sh" > "$DIST/e2e/provision.log" 2>&1 || {
    echo "Falló el aprovisionamiento. Últimas líneas de dist/e2e/provision.log:" >&2
    tail -20 "$DIST/e2e/provision.log" >&2
    exit 1
}

EXPECT_SIM='[SIMULACIÓN] leídos 7, en ventana (7 d) 5, enviados 0, simulados 2, ya avisados 0, sin usuario GLPI 1, sin correo 2, sin caducidad 1, fallidos 0'
EXPECT_SEND='leídos 7, en ventana (7 d) 5, enviados 2, simulados 0, ya avisados 0, sin usuario GLPI 1, sin correo 2, sin caducidad 1, fallidos 0'
EXPECT_DEDUP='leídos 7, en ventana (7 d) 5, enviados 0, simulados 0, ya avisados 2, sin usuario GLPI 1, sin correo 2, sin caducidad 1, fallidos 0'

for m in 11 12; do
    port=$((8000 + m))
    echo; echo "===== GLPI $m"

    echo "-- Instalación"
    check "plugin activo" "1" "$(console $m plugin:list | grep ldappwdreminder | grep -c Enabled)"
    check "tarea registrada en modo externo (CLI)" "2" "$(sql $m "SELECT mode FROM glpi_crontasks WHERE name='$TASK'")"
    check "parámetro de la tarea (ventana)" "7" "$(sql $m "SELECT param FROM glpi_crontasks WHERE name='$TASK'")"
    check "simulación activa por defecto" "1" "$(sql $m "SELECT value FROM glpi_configs WHERE context='plugin:ldappwdreminder' AND name='simulation'")"
    check "notificación creada e INACTIVA" "1/0" "$(sql $m "SELECT CONCAT(COUNT(*),'/',COALESCE(MAX(is_active),'x')) FROM glpi_notifications WHERE event='$TASK'")"
    check "destinatario: el propio usuario (19/1)" "19/1" "$(sql $m "SELECT CONCAT(items_id,'/',type) FROM glpi_notificationtargets WHERE notifications_id=(SELECT id FROM glpi_notifications WHERE event='$TASK')")"
    check "plantilla en 4 idiomas" "4" "$(sql $m "SELECT COUNT(*) FROM glpi_notificationtemplatetranslations WHERE notificationtemplates_id=(SELECT id FROM glpi_notificationtemplates WHERE name='LDAP password expiration reminder')")"

    echo "-- Simulación (CLI)"
    reset_task $m; run_cli $m
    check "resumen de la simulación" "$EXPECT_SIM" "$(summary $m)"
    check "ejecutada en modo CLI" "1" "$(has_log $m 'Run mode: CLI')"
    check "no se encola nada" "0" "$(queue_count $m)"
    check "no se registran alertas" "0" "$(sql $m "SELECT COUNT(*) FROM glpi_alerts WHERE itemtype='User'")"

    echo "-- Envío real"
    boot $m enable-send.php >/dev/null
    ctr exec "ldappwd-glpi$m" sh -c ': > /var/glpi/logs/php-errors.log' 2>/dev/null
    reset_task $m; run_cli $m
    check "resumen del envío" "$EXPECT_SEND" "$(summary $m)"
    check "correos encolados a los usuarios correctos" "jperez@test.local,mgarcia@test.local" "$(sql $m "SELECT GROUP_CONCAT(recipient ORDER BY recipient) FROM glpi_queuednotifications")"
    check "alertas registradas" "2" "$(sql $m "SELECT COUNT(*) FROM glpi_alerts WHERE itemtype='User'")"
    check "correo sin etiquetas ## sin resolver" "0" "$(sql $m "SELECT COUNT(*) FROM glpi_queuednotifications WHERE body_html LIKE '%##%' OR body_text LIKE '%##%'")"
    check "correo con el login y la fecha de caducidad" "1" "$(sql $m "SELECT COUNT(*) FROM glpi_queuednotifications WHERE recipient='jperez@test.local' AND body_html LIKE '%jperez%' AND body_html REGEXP '20[0-9]{2}-[0-9]{2}-[0-9]{2}'")"
    check "php-errors.log vacío (aviso del core silenciado)" "vacío" "$(ctr exec "ldappwd-glpi$m" sh -c '[ -s /var/glpi/logs/php-errors.log ] && echo "con contenido" || echo "vacío"')"

    echo "-- Anti-duplicados"
    reset_task $m; run_cli $m
    check "segundo aviso el mismo día: ya avisados" "$EXPECT_DEDUP" "$(summary $m)"
    check "la cola no crece" "2" "$(queue_count $m)"

    echo "-- Modo GLPI (web, SAPI de Apache)"
    reset_task $m 1
    n=0
    while [ "$n" -lt 80 ] && [ "$(has_log $m 'Run mode: GLPI')" = "0" ]; do
        curl -s -o /dev/null "http://localhost:$port/front/cron.php"; n=$((n + 1))
    done
    check "la tarea en modo interno se ejecuta por web" "1" "$(has_log $m 'Run mode: GLPI')"

    echo "-- Worker CLI de la imagen oficial (modo externo, hasta 90 s)"
    reset_task $m 2
    n=0
    while [ "$n" -lt 18 ] && [ "$(has_log $m 'Run mode: CLI')" = "0" ]; do sleep 5; n=$((n + 1)); done
    check "el worker de la imagen lanza la tarea sin intervención" "1" "$(has_log $m 'Run mode: CLI')"

    echo "-- Desinstalación y reinstalación"
    console $m plugin:deactivate ldappwdreminder >/dev/null; console $m plugin:uninstall ldappwdreminder >/dev/null
    check "desinstalar: sin tarea" "0" "$(sql $m "SELECT COUNT(*) FROM glpi_crontasks WHERE itemtype LIKE 'GlpiPlugin%'")"
    check "desinstalar: sin configuración" "0" "$(sql $m "SELECT COUNT(*) FROM glpi_configs WHERE context='plugin:ldappwdreminder'")"
    check "desinstalar: sin alertas" "0" "$(sql $m "SELECT COUNT(*) FROM glpi_alerts WHERE itemtype='User'")"
    check "desinstalar: conserva la notificación y la plantilla" "1/1" "$(sql $m "SELECT CONCAT((SELECT COUNT(*) FROM glpi_notifications WHERE event='$TASK'),'/',(SELECT COUNT(*) FROM glpi_notificationtemplates WHERE name='LDAP password expiration reminder'))")"
    console $m plugin:install ldappwdreminder --username=glpi >/dev/null; console $m plugin:activate ldappwdreminder >/dev/null
    check "reinstalar: tarea en modo externo" "2" "$(sql $m "SELECT mode FROM glpi_crontasks WHERE name='$TASK'")"
    check "reinstalar: no duplica la notificación" "1" "$(sql $m "SELECT COUNT(*) FROM glpi_notifications WHERE event='$TASK'")"
done

echo
if [ "$FAILS" -eq 0 ]; then
    echo "E2E OK: $CHECKS comprobaciones."
    exit 0
fi
echo "E2E FALLÓ: $FAILS de $CHECKS comprobaciones."
exit 1
