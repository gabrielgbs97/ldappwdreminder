# Changelog

Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions follow
[Semantic Versioning](https://semver.org/).

## [1.0.0] - 2026-12-01

Initial version.

### Added

- Daily automatic action that reads Active Directory with a paged search and the
  `msDS-UserPasswordExpiryTimeComputed` attribute (which already applies the domain policy and
  Fine-Grained Password Policies) and warns accounts with `0 <= days left < window`. The window is the
  task parameter (7 by default).
- Notification event `ldapUserPwdExpiresReminder` raised on the GLPI `User` itself, with the tags
  `##user.ldap.password.expiration.date##`, `##user.ldap.password.days_left##` and
  `##user.ldap.login##`.
- Reuses the settings and connection of the GLPI LDAP directory (`AuthLDAP`), including TLS and
  replicas.
- At most one notice per user and day; optional mode that warns only at thresholds (for example
  14, 7, 3 and 1 days).
- Settings page: LDAP directory, window in days, simulation mode (on by default), test login,
  maximum notices per run and thresholds.
- Notification template in Catalan, Spanish and English, using the colors of the GLPI theme in use; it
  is created together with an **inactive** notification, and a button regenerates it with the current
  theme without overwriting a hand-edited template.
- Task registered in external (CLI) mode, compatible with the worker of the official GLPI images;
  it also works from the web cron.
- Compatible with GLPI 11.0.x and 12.0.x and PHP 8.2 or later. `ca_ES` and `es_ES` translations.
- Unit tests (PHPUnit), static analysis (PHPStan level 8 against GLPI 11.0.13 and 12.0.2) and
  end-to-end tests with the official GLPI images and a Samba AD.

### Notes

- Not yet verified against a Windows Active Directory (Samba only), nor with LDAPS or STARTTLS.
- Uninstalling removes the task, the alerts and the settings; the notification and the template are
  kept.

[1.0.0]: https://github.com/gabrielgbs97/ldappwdreminder/releases/tag/v1.0.0
