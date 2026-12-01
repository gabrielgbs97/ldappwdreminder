# LDAP Password Reminder (ldappwdreminder)

[English](README.md) · **Español**

Plugin de GLPI que avisa por correo a los usuarios LDAP / Active Directory de que su contraseña
está a punto de caducar.

GLPI solo gestiona la caducidad de contraseñas de usuarios locales (`Auth::DB_GLPI`). Este plugin
registra una **acción automática diaria** que recorre el AD, calcula los días que le quedan a cada
cuenta y, dentro de la ventana de aviso, lanza el evento de notificación `ldapUserPwdExpiresReminder`
sobre el `User` de GLPI. El correo se gestiona con las notificaciones y plantillas estándar.

- GLPI **11.0.x** y **12.0.x** (una sola base de código, sin ramas por versión).
- PHP **8.2** o superior. Extensión `ldap` obligatoria.
- Sin dependencias Composer propias.

## Capturas

| Página de configuración | Correo recibido |
|---|---|
| ![Página de configuración](assets/screenshots/settings.png) | ![Correo de aviso de caducidad](assets/screenshots/email.png) |

## Instalación

1. Copiar la carpeta a `plugins/ldappwdreminder` (el nombre de la carpeta debe ser ese).
2. En GLPI: *Configurar › Plugins*, instalar y activar.
3. La instalación crea la acción automática, la configuración con valores por defecto y una
   **notificación inactiva** con su plantilla (ver más abajo).

Al desinstalar se borran la tarea, las alertas y la configuración. **No** se borran la notificación
ni la plantilla (pueden haberse personalizado). Al reinstalar no se duplican; como el plugin ya no
puede saber si la plantilla se editó, el botón *Regenerar plantilla* pedirá marcar *Sobrescribir*.

## Configuración

*Configurar › Plugins › LDAP password reminder*, o desde la lista de plugins.

| Ajuste | Descripción |
|---|---|
| Directorio LDAP | Directorio `AuthLDAP` a leer. Vacío = el directorio activo marcado como predeterminado. |
| Ventana (días) | Es el **parámetro de la acción automática** (por defecto 7); se edita aquí o en *Configurar › Acciones automáticas*. |
| Modo simulación | Solo escribe el log; no lanza notificaciones ni registra alertas. **Activo por defecto.** |
| Usuario de prueba | Si se rellena, solo se procesa ese `sAMAccountName`. Con la simulación desactivada, el aviso se envía de verdad **solo a esa cuenta**: sirve para probar el correo sin afectar al resto. La ventana se aplica igual, así que con una ventana grande entra la propia cuenta. |
| Máximo por ejecución | Límite de avisos por ejecución (0 = sin límite). Si se alcanza, la tarea devuelve «parcial». |
| Avisar solo en umbrales | En vez de a diario, avisa al entrar en cada tramo (p. ej. `14,7,3,1`). **La ventana debe ser el umbral mayor + 1** (la regla es `días restantes < ventana`): para `14,7,3,1`, ventana 15. Con 14 el primer aviso saltaría con 13 días restantes. |

Para no duplicar avisos se usa `glpi_alerts` (`User`, `Alert::NOTICE`): nunca se envían dos avisos
el mismo día natural aunque la tarea se lance varias veces. Se compara con `UNIX_TIMESTAMP()` de la
base de datos, no con la zona horaria de PHP, que puede diferir entre web y CLI.

### Puesta en marcha recomendada

1. Dejar el **Modo simulación** activo y ejecutar la tarea a mano. El log
   (*Configurar › Acciones automáticas*) lista las cuentas que se avisarían, y no se envía nada:
   ```
   php front/cron.php --force ldapUserPwdExpiresReminder
   ```
2. Revisar y **activar la notificación** «LDAP password expiration reminder»
   (*Configurar › Notificaciones*) y los correos en *Configurar › Notificaciones › Configuración*.
3. Probar con una sola cuenta (la propia, por ejemplo):
   1. Rellenar **Usuario de prueba** con su `sAMAccountName`. Solo se procesa esa cuenta.
   2. Aumentar **Ventana (días)** (por ejemplo a 90) para forzar un aviso: una cuenta solo se avisa
      cuando `0 <= días restantes < ventana`, así que la ventana debe ser mayor que los días que le
      quedan a la contraseña de esa cuenta.
   3. Desactivar el **Modo simulación** y ejecutar la tarea. El aviso se envía de verdad solo a esa
      cuenta, y aparece en *Administración › Cola de notificaciones*.
4. Pasar a producción: vaciar **Usuario de prueba**, dejar **Ventana (días)** en el valor que
   corresponda (por defecto 7) y el **Modo simulación** desactivado. El aviso de prueba **sí** queda
   registrado en `glpi_alerts`, así que esa cuenta no recibirá otro el mismo día.

Si la notificación está inactiva y el **Modo simulación** está desactivado, la tarea se detiene con un
error claro en lugar de recorrer el AD para nada.

## Plantilla de notificación

Se crea una plantilla en catalán, castellano e inglés (la fila por defecto usa el idioma de la
instancia si hay texto para él, y si no inglés). Su aspecto sigue el de las tarjetas de GLPI y **toma
los colores del tema de GLPI en uso**.

Los correos no admiten variables CSS y GLPI no ofrece una API con los colores resueltos, así que se
resuelven a hex al generar la plantilla. Si se cambia de tema, en la página de configuración está el
botón **Regenerar plantilla con el tema actual**. No sobrescribe una plantilla editada a mano salvo
que se marque la casilla correspondiente.

### Etiquetas disponibles

`NotificationTargetUser::getTags()` no tiene hook, así que estas etiquetas **no aparecen en la lista
del editor**, pero se sustituyen igualmente:

| Etiqueta | Valor |
|---|---|
| `##user.ldap.password.expiration.date##` | Fecha y hora de caducidad (`Html::convDateTime`) |
| `##user.ldap.password.days_left##` | Días completos restantes |
| `##user.ldap.login##` | `sAMAccountName` |
| `##user.name##`, `##user.action##`, … | Las del propio `NotificationTargetUser` |

El destinatario es el propio usuario (`Notification::USER`), igual que `passwordexpires`.

## Permisos LDAP

La cuenta de lectura (`rootdn` del directorio en GLPI) debe poder leer `msDS-UserPasswordExpiryTimeComputed`.
Es un atributo calculado por AD a partir de `pwdLastSet` y la política aplicable (dominio o FGPP).

Verificado contra **Samba AD DC** (entorno de pruebas): lo devuelve la cuenta `Administrator`, con la
política del dominio, con una FGPP (PSO) de 30 días, `0` para «cambiar al próximo inicio» y
`9223372036854775807` para «no caduca».

Si el atributo llegara vacío para todas las cuentas, lo primero que hay que revisar son los permisos
de lectura de esa cuenta sobre los objetos de usuario. Se ve en la primera ejecución en simulación
(el log cuenta las cuentas «sin caducidad»).

## Desarrollo

### Motor de contenedores

Tests, análisis y e2e se ejecutan en contenedores, sin instalar PHP en la máquina. El motor
es el comando `docker` **por defecto, sin ninguna detección**. Para usar Podman (porque no hay wrapper de
`docker`, o porque está fuera del `PATH`) se define `CONTAINER_ENGINE` con un único comando o ruta:

```
CONTAINER_ENGINE=podman make
CONTAINER_ENGINE=/opt/podman/bin/podman make e2e
```

### Construcción completa

A partir de las fuentes: tests unitarios, análisis estático, empaquetado y, opcionalmente, e2e. Se
detiene en el primer paso que falle, así que no se empaqueta con tests o análisis en rojo.

```
make                 # PHPUnit (PHP 8.2, 8.4, 8.5) + PHPStan (GLPI 11 y 12) + zip   = tools/build.sh
make e2e             # lo anterior + e2e con GLPI 11 y 12 sobre el zip               = tools/build.sh --e2e
make test            # solo lint y PHPUnit
make analyse         # solo PHPStan
make package         # solo el zip
```

Además del motor, hacen falta `zip` y `msgfmt` para empaquetar. Opciones de `tools/build.sh`:
`--skip-tests`, `--skip-analysis`, `--versions "8.2"`.

El resultado es `dist/ldappwdreminder-<versión>.zip` (más su `.sha256`). La versión sale de
`LDAPPWDREMINDER_VERSION` en `setup.php`. El zip es **reproducible** (mismas fuentes, mismo hash) y
contiene solo lo que GLPI necesita dentro de `plugins/ldappwdreminder/`: `setup.php`, `hook.php`,
`src/`, `front/`, `locales/` (con los `.mo` compilados desde los `.po`), `README.md`, `README.es.md`,
`CHANGELOG.md`, `logo.png` y `docs/`. No lleva
`tests/`, `tools/`, ni nada de git.

### Tests unitarios (PHPUnit)

Sin Composer: PHPUnit y PHPStan se ejecutan como **PHAR**. `tools/fetch-tools.sh` los descarga a
`.cache/tools/`:

- **PHPUnit, serie 11.5 flotante:** se toma la última 11.5.x (cuando salga la 11.5.59 se usará sola en
  una caché nueva, o con `tools/fetch-tools.sh --update`). Al flotar no tiene hash fijado; la versión
  resuelta queda en `.cache/tools/phpunit.version`.
- **PHPStan, versión y SHA-256 fijados** (el hash se fijó a partir de la primera descarga, sin
  contrastarlo con una firma independiente). Para actualizarlo se cambian versión y hash en el script.

Los tests están en `tests/Unit/` y cubren la lógica pura (FILETIME, ventana, política anti-duplicados,
parseo LDAP, paleta del tema y plantilla), sin arrancar GLPI. Se ejecutan en PHP 8.2, 8.4 y 8.5; los de
escapado LDAP se saltan si la imagen no trae `ext-ldap`. `tests/bootstrap.php` trae su propio autoloader
PSR-4.

### Análisis estático (PHPStan)

`tools/phpstan.sh` analiza el plugin a **nivel 8 contra el código fuente real de GLPI 11.0.13 y de
12.0.2** (descarga su `src/` a `.cache/` la primera vez). Así detecta llamadas a API que no existan en
una de las dos versiones: por ejemplo, `DBmysql::insertOrDie()` pasa contra 11 y falla contra 12. El
plugin solo es válido si pasa contra ambas.

### Pruebas de extremo a extremo (solo pruebas, nunca producción)

`make e2e` prueba **el zip**, no el árbol del repo. Levanta las **imágenes oficiales** GLPI
11.0.13 (puerto 8011) y 12.0.2 (puerto 8012), MariaDB 11.8.x (como el despliegue real) y un Samba AD DC
fijado por digest SHA-256 con cuentas de prueba, y
comprueba en cada GLPI: instalación, simulación, envío real (cola, alertas, etiquetas, log de PHP),
anti-duplicados, ejecución por web y por el worker CLI de la imagen, desinstalación y reinstalación.
Sale con código distinto de 0 si algo falla y elimina el entorno al terminar (`KEEP=1` para conservarlo).

Cada cuenta de prueba ejercita un camino: en ventana con correo, en ventana sin correo, fuera de
ventana (FGPP), sin caducidad, deshabilitada, «cambiar ya» (`pwdLastSet=0`) y una que no existe en GLPI.

Para trabajar a mano con el entorno:

```
tests/e2e/up.sh          # contenedores y red (PLUGIN_DIR=<carpeta> para montar otra versión)
tests/e2e/provision.sh   # cuentas AD, directorio LDAP, importación de usuarios, instalar el plugin
tests/e2e/down.sh        # elimina todo
```

Login web: `glpi` / `glpi` eligiendo *Base de datos interna de GLPI* como origen.

Las diferencias entre GLPI 11 y 12 encontradas durante el desarrollo están en
[docs/GLPI-11-vs-12.md](docs/GLPI-11-vs-12.md) (en inglés).
Cómo se calcula la caducidad, cómo se localizan los usuarios y cómo se ejecuta la tarea (web, CLI y
contenedores) está en [docs/INTERNALS.md](docs/INTERNALS.md) (en inglés).

Las traducciones están en `locales/` (`.po`; los `.mo` se compilan al empaquetar). Para recompilar a
mano: `msgfmt -o locales/ca_ES.mo locales/ca_ES.po`.
