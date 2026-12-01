# Diferencias GLPI 11.0.13 / 12.0.2 relevantes para el plugin

Verificadas leyendo el código fuente de los tags `11.0.13` y `12.0.2`. Donde había diferencia, el
plugin la resuelve con una única base de código (sin ramas por versión).

| Tema | GLPI 11.0.13 | GLPI 12.0.2 | Qué hace el plugin |
|---|---|---|---|
| `CronTask::register()` / `unregister()` | Sin tipos | `(string, string, int, array): bool` / `(string): bool` | Llama con tipos correctos; el cuerpo es idéntico |
| `NotificationTarget::$options` | `public $options = []` | `public array $options = []` | Lee `$target->options` y comprueba `is_array()` |
| Propiedades del target (`data`, `events`, `raiseevent`) | Sin tipo | Tipadas | Solo asigna claves y cadenas, válido en ambos |
| `Hooks::CSRF_COMPLIANT` | Existe, obsoleta desde 11.0.0 | **Eliminada** | No se usa |
| `DBmysql::insertOrDie()` | Existe | **Eliminada** | Usa `insert()` dentro de una transacción |
| `inc/includes.php` | Funciona | **Obsoleto** (emite deprecación) | Las páginas del plugin no lo incluyen |
| `Config::getConfigurationValues/setConfigurationValues` | Sin tipo en `$context` | Igual | Sin cambios |
| `glpi_alerts.itemtype` | `varchar(100)` | `varchar(255)` | Sin efecto (`User` cabe) |
| `$CFG_GLPI` | Array | Objeto `ConfigContainer` (acceso por `[]` válido) | Solo lectura por `[]` |
| `Plugin::checkVersions()` | Claves `exts`, `min`, `max` | Igual | Usa `exts` (no `extensions`); la clave `dev` no existe |
| Valor por defecto del tema | `'auror'` literal | `GLPI_DEFAULT_THEME ?? 'auror'` | Resuelve con `ThemeManager::getCurrentTheme()` |
| CSRF en formularios | `Html::closeForm()` añade `_glpi_csrf_token`; el POST sin token se rechaza | `closeForm()` solo emite `</form>`; `CsrfChecker` comprueba `Sec-Fetch-Site`/`Origin` | Usa `Html::closeForm()`, que es correcto en ambas |
| `Session::getNewCSRFToken()` | Vigente | **Deprecado** (emite aviso, devuelve `""`) | No se usa |
| `Plugin::getWebDir()` | Existe | **No existe** (solo `getPhpDir()`) | No se usa |
| `$_SERVER['PHP_SELF']` en páginas de plugin | `/index.php` (front controller) | `/index.php` | Formularios sin atributo `action` (POST a la URL actual) |

## Idénticos en ambas versiones (verificado)

- Paginación LDAP: `ldap_search()` de 9 argumentos con `LDAP_CONTROL_PAGEDRESULTS` y cookie
  (no `ldap_control_paged_result`, deprecada en PHP 8.4).
- `AuthLDAP::tryToConnectToServer(array $ldap_method, $login, $password)`: descifra con `GLPIKey`,
  conecta, aplica TLS y prueba réplicas.
- `AuthLDAP::isLdapPageSizeAvailable()`.
- `Plugin::doHook()`: el registro se indexa por la **clase del target** (`NotificationTargetUser`), no
  por el item que dispara el evento; el callback recibe el `NotificationTarget`.
- `Hooks::ITEM_GET_DATA` vale `'item_get_datas'` (plural); `ITEM_GET_EVENTS` vale `'item_get_events'`.
- `Notification::USER = 19` (valor de `items_id` del destinatario) y `Notification::USER_TYPE = 1`
  (valor de `type`).
- Autoload PSR-4 de plugins: `GlpiPlugin\<Clave con mayúscula inicial>\` apunta a `src/`.
- `CronTask::launch()` resuelve el método como `"<itemtype>::cron<nombre>"` sin tratar el namespace:
  la tarea debe registrarse con el nombre de clase completo.
- Selección por modo: sin `--force`, CLI lanza solo tareas con `mode = MODE_EXTERNAL` y web solo
  `MODE_INTERNAL`. `register()` solo asigna modo externo si `GLPI_SYSTEM_CRON` está definido.
- El HTML de las plantillas de notificación se guarda en bruto (sin escapar) en la base de datos.

## Particularidad del núcleo (igual en 11 y 12)

`NotificationTargetUser::addDataForTemplate()` hace `$this->data['##user.action##'] = $events[$event]`
con `$events = $this->getEvents()`, que solo contiene los eventos del núcleo. Con un evento de
plugin PHP emite `Undefined array key "ldapUserPwdExpiresReminder"`.

El plugin silencia **solo ese aviso, solo durante la llamada a `raiseEvent`**, con un manejador de
errores acotado que reenvía todo lo demás al manejador de GLPI (`ReminderTask::raise()`), y rellena
`##user.action##` desde el hook `ITEM_GET_DATA`.

## Zona horaria

GLPI sincroniza la zona de la sesión de la BD con la de PHP solo si `use_timezones` está activo. Para
que «mismo día» no dependa de si la tarea corre por web o por CLI, la fecha del último aviso se lee
con `UNIX_TIMESTAMP()` de la BD en lugar de interpretar el texto de la columna con `strtotime()`.

## Temas y colores

No hay ninguna API PHP/Twig que devuelva los colores de un tema (`Glpi\UI\Theme` solo expone clave,
nombre y si es oscuro). Los colores se leen del SCSS del tema: `css/palettes/_<tema>.scss`, o un tema
propio de `GLPI_THEMES_DIR`. Un tema que no declara un valor hereda el de `css/includes/_base.scss`
(por eso `auror` no declara `--tblr-primary-rgb`). En CLI, GLPI copia a la sesión la paleta global
del administrador, así que `ThemeManager::getCurrentTheme()` también funciona en el cron.

## Verificado estáticamente

`tools/phpstan.sh` analiza el plugin a nivel 8 contra el `src/` real de GLPI 11.0.13 y de 12.0.2. Es la
red de seguridad para estas divergencias: una llamada a una API que solo existe en una versión
(`DBmysql::insertOrDie()` es el caso de prueba) falla contra la otra.

## Verificado en ejecución

Con las imágenes oficiales `ghcr.io/glpi-project/glpi:11.0.13` y `:12.0.2` (PHP 8.5.13) y un Samba AD DC
(`tests/e2e/`), con resultados idénticos en ambas versiones:

- Instalación, activación, **desinstalación** (borra tarea, alertas y configuración; conserva la
  notificación y la plantilla) y reinstalación (sin duplicados).
- Lectura paginada real (también con páginas de 2 resultados) y cálculo de caducidad, con política de
  dominio, FGPP, `0` y «no caduca».
- Ejecución en simulación y **envío real** (correo encolado con todas las etiquetas resueltas, alertas
  registradas, sin duplicados al repetir el mismo día).
- Ejecución por **CLI** (`front/cron.php`, `Run mode: CLI`) y por **web** (`Run mode: GLPI`).
- El aviso `Undefined array key "ldapUserPwdExpiresReminder"` del núcleo es real en ambas versiones y el
  manejador acotado del plugin lo silencia (`php-errors.log` vacío).
- Colores del tema: detección de `auror` y `classic` y regeneración de la plantilla; no pisa una
  plantilla editada sin *Sobrescribir*.
- Página de configuración vía web (guardado y token CSRF en 11; sin token en 12).

## Pendiente de verificar

- Contra un **Active Directory de Windows** (solo se probó con Samba).
- LDAPS con certificado propio (las pruebas usan LDAP sin TLS).
- Entrega real del correo: se comprobó la cola (`glpi_queuednotifications`), no un servidor SMTP.
