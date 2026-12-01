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

## Desarrollo

### Motor de contenedores

Todo se ejecuta en contenedores, así que no hace falta PHP. El motor es `docker` por defecto; para
Podman, se exporta `CONTAINER_ENGINE` (un comando o la ruta completa):

```
export CONTAINER_ENGINE=podman                    # o la ruta completa: /ruta/a/podman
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

Más en [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) (tests, análisis estático, entorno e2e),
[docs/INTERNALS.md](docs/INTERNALS.md) (cómo funciona) y
[docs/GLPI-11-vs-12.md](docs/GLPI-11-vs-12.md) (diferencias entre GLPI 11 y 12), todos en inglés.
