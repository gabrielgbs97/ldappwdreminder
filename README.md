# LDAP Password Reminder (ldappwdreminder)

**English** · [Español](README.es.md)

A GLPI plugin that emails LDAP / Active Directory users when their password is about to expire.

GLPI only handles password expiration for local users (`Auth::DB_GLPI`). This plugin registers a
**daily automatic action** that walks the AD, works out how many days each account has left and,
inside the warning window, raises the notification event `ldapUserPwdExpiresReminder` on the GLPI
`User`. The email goes through the standard GLPI notifications and templates.

- GLPI **11.0.x** and **12.0.x** (one code base, no per-version branches).
- PHP **8.2** or later. The `ldap` extension is required.
- No Composer dependencies of its own.

## Screenshots

| Settings page | Email received |
|---|---|
| ![Settings page](assets/screenshots/settings.png) | ![Password expiration email](assets/screenshots/email.png) |

## How expiration is computed

The plugin reads `msDS-UserPasswordExpiryTimeComputed` from AD, which already applies the domain
policy and any Fine-Grained Password Policy, and converts it from FILETIME to a Unix timestamp. LDAP
filter: enabled accounts without "password never expires".

- `0` (must change now) and `0x7FFFFFFFFFFFFFFF` (never expires) are ignored.
- Accounts that have already expired are ignored.
- A user is warned when `0 <= daysLeft < window` (whole days, like `TimeSpan.Days`).

The GLPI user is looked up by `name = sAMAccountName`, `authtype = LDAP`, `auths_id = directory`,
active and not deleted. If it does not exist or has no email in GLPI, nothing is sent and the task
log counts it. GLPI resolves the address from the user's default email.

## Installation

1. Copy the folder to `plugins/ldappwdreminder` (the folder must have that name), or use the zip.
2. In GLPI: *Setup › Plugins*, install and activate.
3. Installing creates the automatic action, the settings with their defaults and an **inactive
   notification** with its template (see below).

Uninstalling removes the task, the alerts and the settings. It does **not** remove the notification
or the template (they may have been customised). Reinstalling does not duplicate them; since the
plugin can no longer tell whether the template was edited, the *Regenerate template* button will ask
you to tick *Overwrite*.

## Settings

*Setup › Plugins › LDAP password reminder*, or from the plugin list.

| Setting | Description |
|---|---|
| LDAP directory | The `AuthLDAP` directory to read. Empty = the active directory marked as default. |
| Window (days) | This is the **parameter of the automatic action** (default 7); edit it here or in *Setup › Automatic actions*. |
| Simulation mode | Only writes the log; raises no notifications and records no alerts. **On by default.** |
| Test login | If filled in, only that `sAMAccountName` is processed. With simulation off, the notice is really sent **to that account only**: handy to test the email without touching anyone else. The window still applies, so with a large window your own account falls inside it. |
| Maximum per run | Limit of notices per run (0 = unlimited). If reached, the task reports "partial". |
| Warn only at thresholds | Instead of daily, warn when entering each band (e.g. `14,7,3,1`). **The window must be the largest threshold + 1** (the rule is `days left < window`): for `14,7,3,1`, window 15. With 14 the first notice would fire at 13 days left. |

To avoid duplicates the plugin uses `glpi_alerts` (`User`, `Alert::NOTICE`): two notices are never
sent on the same calendar day, however many times the task runs. The comparison uses the
database's `UNIX_TIMESTAMP()`, not PHP's time zone, which can differ between web and CLI.

### Recommended rollout

1. Leave **simulation mode** on. Run the task by hand and check its log in
   *Setup › Automatic actions*:
   ```
   php front/cron.php --force ldapUserPwdExpiresReminder
   ```
2. Review and **activate the notification** "LDAP password expiration reminder"
   (*Setup › Notifications*), and email in *Setup › Notifications › Configuration*.
3. Test the email with a single account: fill in *Test login* with your own, set a **large window**
   (for example 90) so that account falls inside it, switch simulation off and run the task. Only
   that account is notified; the email shows up in *Administration › Notification queue*.
4. Empty *Test login*, leave the window you want (default 7) and run normally. Note that the test
   notice **is** recorded in `glpi_alerts`, so that account will not get another one the same day.

If the notification is inactive and the task is not simulating, it stops with a clear error instead
of walking the AD for nothing.

## Notification template

A template is created in Catalan, Spanish and English (the default row uses the instance language if
there is text for it, English otherwise). Its look follows GLPI's cards and it **takes its colors from
the GLPI theme in use**: the accent comes from `--tblr-primary-rgb` and the top bar from
`--glpi-mainmenu-bg` of the theme, with white or dark text depending on contrast. Emails are always
drawn on a light background, even with a dark theme.

Emails cannot use CSS variables and GLPI offers no API with the resolved colors, so they are resolved
to hex when the template is generated. If you change the theme, the settings page has a **Regenerate
template with the current theme** button. It does not overwrite a hand-edited template unless you
tick the matching box.

### Available tags

`NotificationTargetUser::getTags()` has no hook, so these tags **do not show up in the editor's
list**, but they are substituted all the same:

| Tag | Value |
|---|---|
| `##user.ldap.password.expiration.date##` | Expiration date and time (`Html::convDateTime`) |
| `##user.ldap.password.days_left##` | Whole days left |
| `##user.ldap.login##` | `sAMAccountName` |
| `##user.name##`, `##user.action##`, … | Those of `NotificationTargetUser` itself |

The recipient is the user themselves (`Notification::USER`), as with `passwordexpires`.

## Running it: web, CLI and containers

GLPI launches only **external-mode** tasks from the CLI (`php front/cron.php`), and only
**internal-mode** tasks from the web (with page traffic). The plugin registers the task in
**external (CLI) mode**, like the equivalent core task (`passwordexpiration`).

This was measured on the official images `ghcr.io/glpi-project/glpi:11.0.13` and `:12.0.2`: their
`glpi-cron` process launches external tasks every minute as `www-data`, and the image does **not**
define `GLPI_SYSTEM_CRON`. An internal-mode task is **not** run by that worker (tested over two
cycles), only by web traffic. With external mode it runs in under a minute.

If your instance has **no CLI cron** (neither an image worker nor a system cron), switch the task to
*GLPI mode* in *Setup › Automatic actions*. `allowmode` includes both, and
`php front/cron.php --force ldapUserPwdExpiresReminder` always works.

Things to check in a container:

- **`ext-ldap` in PHP-CLI and in the web server**: `php -m | grep ldap`. The official image has it
  (PHP 8.5.13 in both). The plugin requirement is only checked in the web context.
- **LDAPS**: the CA must be visible to the CLI process. A variable like `LDAPTLS_CACERT` defined only
  in the FPM pool does not reach the cron.
- **User**: run the cron as the web server user. GLPI rejects root unless `--allow-superuser`, and a
  log file created by root stops being writable by the web server.
- **Mail queue**: the plugin only *queues* the notices. The core automatic action
  `queuednotification` sends them, and email must be enabled in *Setup › Notifications*.

## LDAP permissions

The read account (the directory's `rootdn` in GLPI) must be able to read
`msDS-UserPasswordExpiryTimeComputed`. It is an attribute computed by AD from `pwdLastSet` and the
applicable policy (domain or FGPP).

Verified against **Samba AD DC** (test environment): the `Administrator` account gets it with the
domain policy, with a 30-day FGPP (PSO), `0` for "change at next logon" and `9223372036854775807` for
"never expires". **It has not been verified against a Windows Active Directory**: if it came back
empty for every account there, first check that account's read permissions on the user objects. You
can see it in the first simulated run (the log counts the "no expiry" accounts).

## Development

### Container engine

Tests, analysis and e2e run in containers, with no PHP installed on the machine. The engine is the
`docker` command **by default, with no detection at all**. To use Podman (because there is no `docker`
wrapper, or because it is outside `PATH`) set `CONTAINER_ENGINE` to a single command or path:

```
CONTAINER_ENGINE=podman make
CONTAINER_ENGINE=/opt/podman/bin/podman make e2e
```

### Full build

From the sources: unit tests, static analysis, packaging and, optionally, e2e. It stops at the first
step that fails, so nothing is packaged with red tests or analysis.

```
make                 # PHPUnit (PHP 8.2, 8.4, 8.5) + PHPStan (GLPI 11 and 12) + zip   = tools/build.sh
make e2e             # the above + e2e on GLPI 11 and 12 using the zip                = tools/build.sh --e2e
make test            # lint and PHPUnit only
make analyse         # PHPStan only
make package         # the zip only
```

Besides the engine, packaging needs `zip` and `msgfmt`. `tools/build.sh` options: `--skip-tests`,
`--skip-analysis`, `--versions "8.2"`.

The result is `dist/ldappwdreminder-<version>.zip` (plus its `.sha256`). The version comes from
`LDAPPWDREMINDER_VERSION` in `setup.php`. The zip is **reproducible** (same sources, same hash) and
holds only what GLPI needs inside `plugins/ldappwdreminder/`: `setup.php`, `hook.php`, `src/`,
`front/`, `locales/` (with the `.mo` files compiled from the `.po`), `README.md`, `README.es.md`,
`CHANGELOG.md`, `logo.png` and `docs/`. It has no `tests/`, `tools/` or anything from git.

### Unit tests (PHPUnit)

No Composer: PHPUnit and PHPStan run as **PHARs**. `tools/fetch-tools.sh` downloads them to
`.cache/tools/`:

- **PHPUnit, floating 11.5 series:** the latest 11.5.x is used (when 11.5.59 comes out it will be
  picked up on a fresh cache, or with `tools/fetch-tools.sh --update`). Being floating it has no
  pinned hash; the resolved version is kept in `.cache/tools/phpunit.version`.
- **PHPStan, version and SHA-256 pinned** (the hash was pinned from the first download, without
  checking it against an independent signature). To update it, change the version and hash in the
  script.

The tests live in `tests/Unit/` and cover the pure logic (FILETIME, window, anti-duplicate policy,
LDAP parsing, theme palette and template), without booting GLPI. They run on PHP 8.2, 8.4 and 8.5; the
LDAP-escaping ones are skipped if the image has no `ext-ldap`. `tests/bootstrap.php` brings its own
PSR-4 autoloader.

### Static analysis (PHPStan)

`tools/phpstan.sh` analyses the plugin at **level 8 against the real source code of GLPI 11.0.13 and
12.0.2** (it downloads their `src/` to `.cache/` the first time). That way it catches calls to APIs
missing in one of the two versions: for example, `DBmysql::insertOrDie()` passes against 11 and fails
against 12. The plugin is only valid if it passes against both.

### End-to-end tests (tests only, never production)

`make e2e` tests **the zip**, not the repo tree. It starts the **official images** GLPI 11.0.13
(port 8011) and 12.0.2 (port 8012), MariaDB 11.8.x (as in the real deployment) and a Samba AD DC pinned
by SHA-256 digest with test accounts, and checks on each GLPI: installation, simulation, real sending
(queue, alerts, tags, PHP log), anti-duplicates, running from
the web and from the image's CLI worker, uninstall and reinstall. It exits non-zero if anything fails and
removes the environment when done (`KEEP=1` keeps it).

Each test account exercises one path: in window with email, in window without email, outside the
window (FGPP), no expiry, disabled, "change now" (`pwdLastSet=0`) and one that does not exist in GLPI.

To work with the environment by hand:

```
tests/e2e/up.sh          # containers and network (PLUGIN_DIR=<folder> to mount another version)
tests/e2e/provision.sh   # AD accounts, LDAP directory, user import, plugin install
tests/e2e/down.sh        # removes everything
```

Web login: `glpi` / `glpi`, choosing *GLPI internal database* as the source.

The differences between GLPI 11 and 12 found during development are in
[docs/DIFERENCIAS-11-12.md](docs/DIFERENCIAS-11-12.md) (in Spanish).

Translations are in `locales/` (`.po`; the `.mo` files are compiled when packaging). To recompile by
hand: `msgfmt -o locales/ca_ES.mo locales/ca_ES.po`.
