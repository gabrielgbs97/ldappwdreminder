#!/bin/sh
# AUTOMATIC end-to-end test of the package (tests ONLY, never production).
#
#   tests/e2e/run.sh                # packages, starts the environment, checks, and removes it
#   KEEP=1 tests/e2e/run.sh         # does not remove the environment at the end (to inspect it)
#   ZIP=dist/other.zip tests/e2e/run.sh   # test a specific zip instead of packaging
#
# Tests the extracted ZIP (not the repo tree) on the official GLPI 11.0.13 and 12.0.2 images
# with a Samba AD DC. Exits with code 0 only if every check passes.
#
# Engine: CONTAINER_ENGINE (docker by default; see tools/lib.sh).
set -u

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
. "$ROOT/tools/lib.sh"
DIST="$ROOT/dist"
E2E="$ROOT/tests/e2e"
TASK=ldapUserPwdExpiresReminder

CHECKS=0
FAILS=0

# --- Helpers ----------------------------------------------------------------------------------------
check() { # name expected got
    CHECKS=$((CHECKS + 1))
    if [ "$2" = "$3" ]; then
        printf '  ok    %s\n' "$1"
    else
        FAILS=$((FAILS + 1))
        printf '  FAIL  %s\n        expected: %s\n        got:      %s\n' "$1" "$2" "$3"
    fi
}

sql()     { ctr exec ldappwd-db mariadb -uroot -proot --default-character-set=utf8mb4 "glpi$1" -N -e "$2" 2>/dev/null; }
console() { _m=$1; shift; ctr exec "ldappwd-glpi$_m" /var/www/glpi/bin/console "$@" --no-interaction 2>&1; }
boot()    { ctr exec "ldappwd-glpi$1" php /opt/e2e/boot.php "/opt/e2e/$2" 2>&1; }
run_cli() { ctr exec "ldappwd-glpi$1" php /var/www/glpi/front/cron.php --force "$TASK" >/dev/null 2>&1; }

task_id()  { sql "$1" "SELECT id FROM glpi_crontasks WHERE name='$TASK'"; }
reset_task() { # major [mode]
    sql "$1" "DELETE FROM glpi_crontasklogs WHERE crontasks_id=$(task_id "$1");
              UPDATE glpi_crontasks SET lastrun=NULL, state=1, mode=${2:-2} WHERE name='$TASK'"
}
summary() {
    sql "$1" "SELECT content FROM glpi_crontasklogs WHERE crontasks_id=$(task_id "$1") AND content LIKE '%scanned%' ORDER BY id DESC LIMIT 1"
}
has_log() { # major text
    sql "$1" "SELECT COUNT(*) FROM glpi_crontasklogs WHERE crontasks_id=$(task_id "$1") AND content LIKE '$2%'"
}
queue_count() { sql "$1" "SELECT COUNT(*) FROM glpi_queuednotifications"; }

cleanup() {
    if [ "${KEEP:-0}" = "1" ]; then
        echo; echo "KEEP=1: the environment is still up (tests/e2e/down.sh removes it)."
    else
        echo; "$E2E/down.sh"
    fi
}

# --- Package and environment ------------------------------------------------------------------------
if [ -z "${ZIP:-}" ]; then
    "$ROOT/tools/package.sh" || exit 1
    ZIP="$(ls "$DIST"/ldappwdreminder-*.zip | head -1)"
fi
[ -f "$ZIP" ] || { echo "The zip does not exist: $ZIP" >&2; exit 1; }

echo "== Testing $ZIP"
rm -rf "$DIST/e2e"; mkdir -p "$DIST/e2e"
pkg_image || exit 1
ZIPDIR="$(cd "$(dirname "$ZIP")" && pwd)"
ctr run --rm -v "$ZIPDIR":/z:ro "$PKG_IMAGE" sh -ec 'unzip -q "/z/$1" -d /x && tar -C /x -cf - .' _ "$(basename "$ZIP")" \
    | tar -xf - -C "$DIST/e2e" || exit 1
[ -f "$DIST/e2e/ldappwdreminder/setup.php" ] || { echo "The zip has no ldappwdreminder/setup.php" >&2; exit 1; }

"$E2E/down.sh" >/dev/null 2>&1
trap cleanup EXIT
echo "== Starting the environment (the first time it takes longer because of the image downloads)"
PLUGIN_DIR="$DIST/e2e/ldappwdreminder" "$E2E/up.sh" || exit 1
"$E2E/provision.sh" > "$DIST/e2e/provision.log" 2>&1 || {
    echo "Provisioning failed. Last lines of dist/e2e/provision.log:" >&2
    tail -20 "$DIST/e2e/provision.log" >&2
    exit 1
}

EXPECT_SIM='[SIMULATION] scanned 7, in window (7 d) 5, sent 0, simulated 2, already notified 0, no GLPI user 1, no email 2, no expiry 1, failed 0'
EXPECT_SEND='scanned 7, in window (7 d) 5, sent 2, simulated 0, already notified 0, no GLPI user 1, no email 2, no expiry 1, failed 0'
EXPECT_DEDUP='scanned 7, in window (7 d) 5, sent 0, simulated 0, already notified 2, no GLPI user 1, no email 2, no expiry 1, failed 0'

for m in 11 12; do
    port=$((8000 + m))
    echo; echo "===== GLPI $m"

    echo "-- Installation"
    check "plugin active" "1" "$(console $m plugin:list | grep ldappwdreminder | grep -c Enabled)"
    check "task registered in external (CLI) mode" "2" "$(sql $m "SELECT mode FROM glpi_crontasks WHERE name='$TASK'")"
    check "task parameter (window)" "7" "$(sql $m "SELECT param FROM glpi_crontasks WHERE name='$TASK'")"
    check "simulation on by default" "1" "$(sql $m "SELECT value FROM glpi_configs WHERE context='plugin:ldappwdreminder' AND name='simulation'")"
    check "notification created and INACTIVE" "1/0" "$(sql $m "SELECT CONCAT(COUNT(*),'/',COALESCE(MAX(is_active),'x')) FROM glpi_notifications WHERE event='$TASK'")"
    check "recipient: the user themselves (19/1)" "19/1" "$(sql $m "SELECT CONCAT(items_id,'/',type) FROM glpi_notificationtargets WHERE notifications_id=(SELECT id FROM glpi_notifications WHERE event='$TASK')")"
    check "template in 4 languages" "4" "$(sql $m "SELECT COUNT(*) FROM glpi_notificationtemplatetranslations WHERE notificationtemplates_id=(SELECT id FROM glpi_notificationtemplates WHERE name='LDAP password expiration reminder')")"

    echo "-- Simulation (CLI)"
    reset_task $m; run_cli $m
    check "simulation summary" "$EXPECT_SIM" "$(summary $m)"
    check "run in CLI mode" "1" "$(has_log $m 'Run mode: CLI')"
    check "nothing is queued" "0" "$(queue_count $m)"
    check "no alerts are recorded" "0" "$(sql $m "SELECT COUNT(*) FROM glpi_alerts WHERE itemtype='User'")"

    echo "-- Real sending"
    boot $m enable-send.php >/dev/null
    ctr exec "ldappwd-glpi$m" sh -c ': > /var/glpi/logs/php-errors.log' 2>/dev/null
    reset_task $m; run_cli $m
    check "sending summary" "$EXPECT_SEND" "$(summary $m)"
    check "emails queued to the right users" "jperez@test.local,mgarcia@test.local" "$(sql $m "SELECT GROUP_CONCAT(recipient ORDER BY recipient) FROM glpi_queuednotifications")"
    check "alerts recorded" "2" "$(sql $m "SELECT COUNT(*) FROM glpi_alerts WHERE itemtype='User'")"
    check "email without unresolved ## tags" "0" "$(sql $m "SELECT COUNT(*) FROM glpi_queuednotifications WHERE body_html LIKE '%##%' OR body_text LIKE '%##%'")"
    check "email with the login and the expiration date" "1" "$(sql $m "SELECT COUNT(*) FROM glpi_queuednotifications WHERE recipient='jperez@test.local' AND body_html LIKE '%jperez%' AND body_html REGEXP '20[0-9]{2}-[0-9]{2}-[0-9]{2}'")"
    check "php-errors.log empty (core notice silenced)" "empty" "$(ctr exec "ldappwd-glpi$m" sh -c '[ -s /var/glpi/logs/php-errors.log ] && echo "has content" || echo "empty"')"

    echo "-- Anti-duplicates"
    reset_task $m; run_cli $m
    check "second notice the same day: already notified" "$EXPECT_DEDUP" "$(summary $m)"
    check "the queue does not grow" "2" "$(queue_count $m)"

    echo "-- GLPI mode (web, Apache SAPI)"
    reset_task $m 1
    n=0
    while [ "$n" -lt 80 ] && [ "$(has_log $m 'Run mode: GLPI')" = "0" ]; do
        curl -s -o /dev/null "http://localhost:$port/front/cron.php"; n=$((n + 1))
    done
    check "the internal-mode task runs from the web" "1" "$(has_log $m 'Run mode: GLPI')"

    echo "-- CLI worker of the official image (external mode, up to 90 s)"
    reset_task $m 2
    n=0
    while [ "$n" -lt 18 ] && [ "$(has_log $m 'Run mode: CLI')" = "0" ]; do sleep 5; n=$((n + 1)); done
    check "the image worker launches the task unattended" "1" "$(has_log $m 'Run mode: CLI')"

    echo "-- Uninstall and reinstall"
    console $m plugin:deactivate ldappwdreminder >/dev/null; console $m plugin:uninstall ldappwdreminder >/dev/null
    check "uninstall: no task" "0" "$(sql $m "SELECT COUNT(*) FROM glpi_crontasks WHERE itemtype LIKE 'GlpiPlugin%'")"
    check "uninstall: no settings" "0" "$(sql $m "SELECT COUNT(*) FROM glpi_configs WHERE context='plugin:ldappwdreminder'")"
    check "uninstall: no alerts" "0" "$(sql $m "SELECT COUNT(*) FROM glpi_alerts WHERE itemtype='User'")"
    check "uninstall: keeps the notification and the template" "1/1" "$(sql $m "SELECT CONCAT((SELECT COUNT(*) FROM glpi_notifications WHERE event='$TASK'),'/',(SELECT COUNT(*) FROM glpi_notificationtemplates WHERE name='LDAP password expiration reminder'))")"
    console $m plugin:install ldappwdreminder --username=glpi >/dev/null; console $m plugin:activate ldappwdreminder >/dev/null
    check "reinstall: task in external mode" "2" "$(sql $m "SELECT mode FROM glpi_crontasks WHERE name='$TASK'")"
    check "reinstall: does not duplicate the notification" "1" "$(sql $m "SELECT COUNT(*) FROM glpi_notifications WHERE event='$TASK'")"
done

echo
if [ "$FAILS" -eq 0 ]; then
    echo "E2E OK: $CHECKS checks."
    exit 0
fi
echo "E2E FAILED: $FAILS of $CHECKS checks."
exit 1
