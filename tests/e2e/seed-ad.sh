#!/bin/sh
# Creates the test accounts in the e2e Samba AD. Each one exercises a path of the plugin:
#   jperez, mgarcia   expire in ~5 days (in window, with email)
#   nomail            in window but WITHOUT email -> "no email in GLPI"
#   fgpp              30-day FGPP policy          -> outside the window
#   noexpire          password never expires      -> filtered out by the LDAP filter
#   disabled          disabled account            -> filtered out by the LDAP filter
#   mustchange        pwdLastSet=0 (change now)   -> special value 0, ignored
# The "nolocal" account is created separately (seed-ad.sh late) after syncing GLPI: it exists in AD
# but not in GLPI.
set -eu
. "$(cd "$(dirname "$0")/../.." && pwd)/tools/lib.sh"
ad() { ctr exec ldappwd-ad "$@"; }
PW='Passw0rd!x'

if [ "${1:-}" = "late" ]; then
    ad samba-tool user create nolocal "$PW" --mail-address=nolocal@test.local >/dev/null
    echo "nolocal created"
    exit 0
fi

ad samba-tool domain passwordsettings set --max-pwd-age=5 --min-pwd-age=0 --complexity=off --min-pwd-length=0 >/dev/null
# Check: if something (e.g. the image startup) overwrote the policy, the tests would fail confusingly.
ad samba-tool domain passwordsettings show | grep -Eq 'Maximum password age.*: 5$' \
    || { echo "The password policy did not end up with max-pwd-age=5" >&2; exit 1; }

ad samba-tool user create jperez "$PW" --given-name=Juan --surname=Perez --mail-address=jperez@test.local >/dev/null
ad samba-tool user create mgarcia "$PW" --given-name=Maria --surname=Garcia --mail-address=mgarcia@test.local >/dev/null
ad samba-tool user create nomail "$PW" --given-name=No --surname=Mail >/dev/null
ad samba-tool user create fgpp "$PW" --given-name=Fine --surname=Grained --mail-address=fgpp@test.local >/dev/null
ad samba-tool user create noexpire "$PW" --given-name=No --surname=Expiry --mail-address=noexpire@test.local >/dev/null
ad samba-tool user create disabled "$PW" --mail-address=disabled@test.local >/dev/null
ad samba-tool user create mustchange "$PW" --mail-address=mustchange@test.local --must-change-at-next-login >/dev/null

ad samba-tool user setexpiry noexpire --noexpiry >/dev/null
ad samba-tool user disable disabled >/dev/null
ad samba-tool domain passwordsettings pso create pso30 1 --max-pwd-age=30 --min-pwd-age=0 --complexity=off --min-pwd-length=0 --history-length=0 >/dev/null
ad samba-tool domain passwordsettings pso apply pso30 fgpp >/dev/null

echo "Accounts created."
