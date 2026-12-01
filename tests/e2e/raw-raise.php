<?php
// Raises the event WITHOUT the plugin's error handler, to see whether the core emits the notice.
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
echo count($warnings) . " PHP notice(s) without the plugin handler:\n";
foreach ($warnings as $w) { echo "  $w\n"; }
