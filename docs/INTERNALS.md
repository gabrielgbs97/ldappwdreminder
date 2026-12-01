# Internals

How the plugin works under the hood. For the user-facing description see the [README](../README.md).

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
