<?php
// Activa las notificaciones por correo, la notificación del plugin y desactiva la simulación.
global $DB;
Config::setConfigurationValues('core', [
    'use_notifications'     => 1,
    'notifications_mailing' => 1,
    'admin_email'           => 'glpi@test.local',
    'admin_email_name'      => 'GLPI test',
]);
$DB->update('glpi_notifications', ['is_active' => 1], ['event' => 'ldapUserPwdExpiresReminder']);
Config::setConfigurationValues('plugin:ldappwdreminder', ['simulation' => '0']);
echo "Envío activado.\n";
