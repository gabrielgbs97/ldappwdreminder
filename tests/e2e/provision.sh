#!/bin/sh
# After up.sh: creates the accounts in AD and the LDAP directory in each GLPI, imports the users,
# creates the account that only exists in AD and installs/activates the plugin. Idempotent except for
# the AD seed.
set -eu

HERE="$(cd "$(dirname "$0")" && pwd)"
. "$HERE/../../tools/lib.sh"
P=/opt/e2e

echo "== Waiting for Samba AD"
i=0
# NOTE: "domain level show" reads sam.ldb directly and answers BEFORE the image finishes starting up.
# After provisioning, the image runs "passwordsettings set --max-pwd-age=0" (NOCOMPLEXITY) and only
# then starts the server: seeding before that lets that command overwrite our policy.
# "domain info 127.0.0.1" queries the already running server.
until ctr exec ldappwd-ad samba-tool domain info 127.0.0.1 >/dev/null 2>&1; do
    i=$((i + 1)); [ "$i" -gt 60 ] && { echo "Samba is not responding"; exit 1; }
    sleep 5
done

echo "== Test accounts in AD"
"$HERE/seed-ad.sh"

for major in 11 12; do
    c="ldappwd-glpi$major"
    port=$((8000 + major))
    echo "== GLPI $major"

    # The image installs GLPI and only then starts Apache: the login page answers when it is ready.
    i=0
    until [ "$(curl -s -o /dev/null -w '%{http_code}' "http://localhost:$port/" 2>/dev/null)" = "200" ]; do
        i=$((i + 1)); [ "$i" -gt 60 ] && { echo "GLPI $major is not responding on port $port" >&2; exit 1; }
        sleep 5
    done

    ctr exec "$c" php "$P/boot.php" "$P/setup-ldap.php"

    # The import can fail right after AD starts: retry and show the error.
    n=0
    until out="$(ctr exec "$c" /var/www/glpi/bin/console ldap:synchronize_users --only-create-new --ldap-server-id=1 --no-interaction 2>&1)"; do
        n=$((n + 1))
        echo "   LDAP import, attempt $n failed:" >&2; echo "$out" | tail -5 >&2
        [ "$n" -ge 5 ] && exit 1
        sleep 10
    done
    echo "   users imported"
done

"$HERE/seed-ad.sh" late

for major in 11 12; do
    c="ldappwd-glpi$major"
    ctr exec "$c" /var/www/glpi/bin/console plugin:install ldappwdreminder --username=glpi --no-interaction
    ctr exec "$c" /var/www/glpi/bin/console plugin:activate ldappwdreminder --no-interaction
done

cat <<MSG

Done. Run the task by hand (it stops with an error until the notification is active):
  $CONTAINER_ENGINE exec ldappwd-glpi12 php /var/www/glpi/front/cron.php --force ldapUserPwdExpiresReminder
and read its log in Setup > Automatic actions, or in the glpi_crontasklogs table.

To activate the notification and email: $CONTAINER_ENGINE exec ldappwd-glpi12 php $P/boot.php $P/enable-send.php
Web login: user glpi / password glpi, choosing "GLPI internal database" as the source.
MSG
