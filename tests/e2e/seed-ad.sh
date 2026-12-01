#!/bin/sh
# Crea las cuentas de prueba en el Samba AD del entorno e2e. Cada una ejercita un camino del plugin:
#   jperez, mgarcia   caducan en ~5 días (en ventana, con correo)
#   sinmail           en ventana pero SIN correo -> "sin correo en GLPI"
#   fgpp              política FGPP de 30 días   -> fuera de ventana
#   noexpire          contraseña que no caduca   -> filtrada por el filtro LDAP
#   deshabilitada     cuenta deshabilitada       -> filtrada por el filtro LDAP
#   mustchange        pwdLastSet=0 (cambiar ya)  -> valor especial 0, se ignora
# La cuenta "nolocal" se crea aparte (seed-ad.sh late) tras sincronizar GLPI: existe en AD pero no en GLPI.
set -eu
. "$(cd "$(dirname "$0")/../.." && pwd)/tools/lib.sh"
ad() { ctr exec ldappwd-ad "$@"; }
PW='Passw0rd!x'

if [ "${1:-}" = "late" ]; then
    ad samba-tool user create nolocal "$PW" --mail-address=nolocal@test.local >/dev/null
    echo "nolocal creada"
    exit 0
fi

ad samba-tool domain passwordsettings set --max-pwd-age=5 --min-pwd-age=0 --complexity=off --min-pwd-length=0 >/dev/null
# Comprobación: si algo (p. ej. el inicio de la imagen) pisara la política, los tests fallarían de forma confusa.
ad samba-tool domain passwordsettings show | grep -Eq 'Maximum password age.*: 5$' \
    || { echo "La política de contraseñas no quedó con max-pwd-age=5" >&2; exit 1; }

ad samba-tool user create jperez "$PW" --given-name=Juan --surname=Perez --mail-address=jperez@test.local >/dev/null
ad samba-tool user create mgarcia "$PW" --given-name=Maria --surname=Garcia --mail-address=mgarcia@test.local >/dev/null
ad samba-tool user create sinmail "$PW" --given-name=Sin --surname=Correo >/dev/null
ad samba-tool user create fgpp "$PW" --given-name=Fine --surname=Grained --mail-address=fgpp@test.local >/dev/null
ad samba-tool user create noexpire "$PW" --given-name=No --surname=Expira --mail-address=noexpire@test.local >/dev/null
ad samba-tool user create deshabilitada "$PW" --mail-address=deshabilitada@test.local >/dev/null
ad samba-tool user create mustchange "$PW" --mail-address=mustchange@test.local --must-change-at-next-login >/dev/null

ad samba-tool user setexpiry noexpire --noexpiry >/dev/null
ad samba-tool user disable deshabilitada >/dev/null
ad samba-tool domain passwordsettings pso create pso30 1 --max-pwd-age=30 --min-pwd-age=0 --complexity=off --min-pwd-length=0 --history-length=0 >/dev/null
ad samba-tool domain passwordsettings pso apply pso30 fgpp >/dev/null

echo "Cuentas creadas."
