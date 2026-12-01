<?php
// Lanza el evento SIN el manejador de errores del plugin, para ver si el core emite el aviso.
global $DB;
$row = $DB->request(['FROM' => 'glpi_users', 'WHERE' => ['name' => 'jperez']])->current();
$user = new User();
$user->getFromDB((int) $row['id']);
$warnings = [];
set_error_handler(static function (int $no, string $str) use (&$warnings) { $warnings[] = "[$no] $str"; return true; });
NotificationEvent::raiseEvent('ldapUserPwdExpiresReminder', $user, [
    'entities_id' => 0, 'ldap_password_expiration' => time() + 86400, 'days_left' => 1, 'ldap_login' => 'jperez',
]);
restore_error_handler();
echo count($warnings) . " aviso(s) PHP sin el manejador del plugin:\n";
foreach ($warnings as $w) { echo "  $w\n"; }
