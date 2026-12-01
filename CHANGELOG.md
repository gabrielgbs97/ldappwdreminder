# Changelog

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/); las versiones siguen
[Versionado Semántico](https://semver.org/lang/es/).

## [1.0.0] - 2026-12-01

Primera versión.

### Añadido

- Acción automática diaria que lee el Active Directory con búsqueda paginada y el atributo
  `msDS-UserPasswordExpiryTimeComputed` (ya aplica la política del dominio y las Fine-Grained Password
  Policies) y avisa a las cuentas con `0 <= días restantes < ventana`. La ventana es el parámetro de la
  tarea (7 por defecto).
- Evento de notificación `ldapUserPwdExpiresReminder` lanzado sobre el propio `User` de GLPI, con las
  etiquetas `##user.ldap.password.expiration.date##`, `##user.ldap.password.days_left##` y
  `##user.ldap.login##`.
- Reutiliza la configuración y la conexión del directorio LDAP de GLPI (`AuthLDAP`), incluidos TLS y
  réplicas.
- Un aviso como máximo por usuario y día; modo opcional que avisa solo en umbrales (por ejemplo
  14, 7, 3 y 1 días).
- Página de configuración: directorio LDAP, ventana de días, modo simulación (activo por defecto), usuario
  de prueba, máximo de avisos por ejecución y umbrales.
- Plantilla de notificación en catalán, castellano e inglés, con los colores del tema de GLPI en uso; se
  crea junto a una notificación **inactiva**, y un botón la regenera con el tema actual sin pisar una
  plantilla editada a mano.
- Tarea registrada en modo externo (CLI), compatible con el worker de las imágenes oficiales de GLPI;
  también funciona desde el cron web.
- Compatible con GLPI 11.0.x y 12.0.x y PHP 8.2 o superior. Traducciones `ca_ES` y `es_ES`.
- Tests unitarios (PHPUnit), análisis estático (PHPStan nivel 8 contra GLPI 11.0.13 y 12.0.2) y pruebas de
  extremo a extremo con las imágenes oficiales de GLPI y un Samba AD.

### Notas

- Sin verificar todavía contra un Active Directory de Windows (solo Samba), ni con LDAPS ni STARTTLS.
- Al desinstalar se borran la tarea, las alertas y la configuración; la notificación y la plantilla se
  conservan.

[1.0.0]: https://github.com/gabrielgbs97/ldappwdreminder/releases/tag/v1.0.0
