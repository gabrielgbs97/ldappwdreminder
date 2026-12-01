# GLPI 11.0.13 / 12.0.2 differences that matter to the plugin

Verified by reading the source code of the `11.0.13` and `12.0.2` tags. Where there was a difference,
the plugin resolves it at runtime with a single code base (no per-version branches).

| Topic | GLPI 11.0.13 | GLPI 12.0.2 | What the plugin does |
|---|---|---|---|
| `CronTask::register()` / `unregister()` | Untyped | `(string, string, int, array): bool` / `(string): bool` | Calls them with the right types; the body is identical |
| `NotificationTarget::$options` | `public $options = []` | `public array $options = []` | Reads `$target->options` and checks `is_array()` |
| Target properties (`data`, `events`, `raiseevent`) | Untyped | Typed | Only assigns keys and strings, valid in both |
| `Hooks::CSRF_COMPLIANT` | Exists, deprecated since 11.0.0 | **Removed** | Not used |
| `DBmysql::insertOrDie()` | Exists | **Removed** | Uses `insert()` inside a transaction |
| `inc/includes.php` | Works | **Obsolete** (emits a deprecation) | The plugin pages do not include it |
| `Config::getConfigurationValues/setConfigurationValues` | Untyped `$context` | Same | No changes |
| `glpi_alerts.itemtype` | `varchar(100)` | `varchar(255)` | No effect (`User` fits) |
| `$CFG_GLPI` | Array | `ConfigContainer` object (`[]` access still valid) | Read-only access through `[]` |
| `Plugin::checkVersions()` | Keys `exts`, `min`, `max` | Same | Uses `exts` (not `extensions`); there is no `dev` key |
| Default theme value | Literal `'auror'` | `GLPI_DEFAULT_THEME ?? 'auror'` | Resolves with `ThemeManager::getCurrentTheme()` |
| CSRF in forms | `Html::closeForm()` adds `_glpi_csrf_token`; a POST without a token is rejected | `closeForm()` only emits `</form>`; `CsrfChecker` checks `Sec-Fetch-Site`/`Origin` | Uses `Html::closeForm()`, which is correct in both |
| `Session::getNewCSRFToken()` | Current | **Deprecated** (emits a notice, returns `""`) | Not used |
| `Plugin::getWebDir()` | Exists | **Does not exist** (only `getPhpDir()`) | Not used |
| `$_SERVER['PHP_SELF']` in plugin pages | `/index.php` (front controller) | `/index.php` | Forms without an `action` attribute (POST to the current URL) |

## Identical in both versions (verified)

- LDAP paging: 9-argument `ldap_search()` with `LDAP_CONTROL_PAGEDRESULTS` and a cookie
  (not `ldap_control_paged_result`, deprecated in PHP 8.4).
- `AuthLDAP::tryToConnectToServer(array $ldap_method, $login, $password)`: decrypts with `GLPIKey`,
  connects, applies TLS and tries replicas.
- `AuthLDAP::isLdapPageSizeAvailable()`.
- `Plugin::doHook()`: the registration is indexed by the **target class** (`NotificationTargetUser`),
  not by the item that raises the event; the callback receives the `NotificationTarget`.
- `Hooks::ITEM_GET_DATA` is `'item_get_datas'` (plural); `ITEM_GET_EVENTS` is `'item_get_events'`.
- `Notification::USER = 19` (value of the recipient's `items_id`) and `Notification::USER_TYPE = 1`
  (value of `type`).
- Plugin PSR-4 autoload: `GlpiPlugin\<Key with initial capital>\` points to `src/`.
- `CronTask::launch()` resolves the method as `"<itemtype>::cron<name>"` without handling the
  namespace: the task must be registered with the full class name.
- Mode selection: without `--force`, the CLI launches only tasks with `mode = MODE_EXTERNAL` and the
  web only `MODE_INTERNAL`. `register()` only sets external mode if `GLPI_SYSTEM_CRON` is defined.
- The HTML of notification templates is stored raw (unescaped) in the database.

## Core quirk (same in 11 and 12)

`NotificationTargetUser::addDataForTemplate()` does `$this->data['##user.action##'] = $events[$event]`
with `$events = $this->getEvents()`, which only holds the core events. With a plugin event PHP emits
`Undefined array key "ldapUserPwdExpiresReminder"`.

The plugin silences **only that notice, only during the `raiseEvent` call**, with a scoped error
handler that forwards everything else to GLPI's handler (`ReminderTask::raise()`), and fills in
`##user.action##` from the `ITEM_GET_DATA` hook.

## Time zone

GLPI syncs the DB session time zone with PHP's only if `use_timezones` is on. So that "same day" does
not depend on whether the task runs from the web or the CLI, the date of the last notice is read with
the DB's `UNIX_TIMESTAMP()` instead of parsing the column text with `strtotime()`.

## Themes and colors

There is no PHP/Twig API that returns a theme's colors (`Glpi\UI\Theme` only exposes key, name and
whether it is dark). The colors are read from the theme's SCSS: `css/palettes/_<theme>.scss`, or a
custom theme from `GLPI_THEMES_DIR`. A theme that does not declare a value inherits the one from
`css/includes/_base.scss` (that is why `auror` does not declare `--tblr-primary-rgb`). On the CLI,
GLPI copies the administrator's global palette into the session, so `ThemeManager::getCurrentTheme()`
also works in the cron.

## Verified statically

`tools/phpstan.sh` analyses the plugin at level 8 against the real `src/` of GLPI 11.0.13 and 12.0.2.
It is the safety net for these divergences: a call to an API that only exists in one version
(`DBmysql::insertOrDie()` is the test case) fails against the other.

## Verified at runtime

With the official images `ghcr.io/glpi-project/glpi:11.0.13` and `:12.0.2` (PHP 8.5.13) and a Samba AD
DC (`tests/e2e/`), with identical results on both versions:

- Install, activation, **uninstall** (removes the task, the alerts and the settings; keeps the
  notification and the template) and reinstall (no duplicates).
- Real paged reading (also with 2-result pages) and expiration computation, with domain policy,
  FGPP, `0` and "never expires".
- Simulation run and **real sending** (email queued with every tag resolved, alerts recorded, no
  duplicates when repeating on the same day).
- Run from the **CLI** (`front/cron.php`, `Run mode: CLI`) and from the **web** (`Run mode: GLPI`).
- The core's `Undefined array key "ldapUserPwdExpiresReminder"` notice is real on both versions and
  the plugin's scoped handler silences it (`php-errors.log` empty).
- Theme colors: detection of `auror` and `classic` and template regeneration; it does not overwrite
  a template edited by hand without *Overwrite*.
- Settings page through the web (saving and CSRF token on 11; no token on 12).
