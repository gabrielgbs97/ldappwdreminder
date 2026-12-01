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

1. Leave **Simulation mode** on and run the task by hand. The log (*Setup › Automatic actions*) lists
   the accounts that would be notified, and nothing is sent:
   ```
   php front/cron.php --force ldapUserPwdExpiresReminder
   ```
2. Review and **activate the notification** "LDAP password expiration reminder"
   (*Setup › Notifications*), and email in *Setup › Notifications › Configuration*.
3. Test with a single account (your own, for instance):
   1. Set **Test login** to its `sAMAccountName`. Only that account is processed.
   2. Increase **Window (days)** (for example to 90) to force a notice: an account is notified only
      when `0 <= days left < window`, so the window must be larger than the days left on that
      account's password.
   3. Switch **Simulation mode** off and run the task. The notice is really sent to that account only,
      and shows up in *Administration › Notification queue*.
4. Go to production: empty **Test login**, set **Window (days)** back to the value you want (default
   7) and leave **Simulation mode** off. The test notice **is** recorded in `glpi_alerts`, so that
   account will not get another one the same day.

If the notification is inactive and **Simulation mode** is off, the task stops with a clear error
instead of walking the AD for nothing.

## Notification template

A template is created in Catalan, Spanish and English (the default row uses the instance language if
there is text for it, English otherwise). Its look follows GLPI's cards and it **takes its colors from
the GLPI theme in use**.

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

## LDAP permissions

The read account (the directory's `rootdn` in GLPI) must be able to read
`msDS-UserPasswordExpiryTimeComputed`. It is an attribute computed by AD from `pwdLastSet` and the
applicable policy (domain or FGPP).

## Development

### Container engine

Everything runs in containers, so no PHP is needed. The engine is `docker` by default; for Podman,
export `CONTAINER_ENGINE` (a command or a full path):

```
export CONTAINER_ENGINE=podman                    # or the full path: /path/to/podman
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

More in [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) (tests, static analysis, end-to-end environment),
[docs/INTERNALS.md](docs/INTERNALS.md) (how it works) and
[docs/GLPI-11-vs-12.md](docs/GLPI-11-vs-12.md) (differences between GLPI 11 and 12).
