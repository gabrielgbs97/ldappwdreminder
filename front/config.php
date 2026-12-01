<?php

/**
 * Página de configuración del plugin.
 *
 * No se incluye inc/includes.php: en GLPI 12 está obsoleto (emite un aviso de deprecación)
 * y en 11 el núcleo ya está arrancado cuando se carga este script.
 */

declare(strict_types=1);

use GlpiPlugin\Ldappwdreminder\Installer;
use GlpiPlugin\Ldappwdreminder\ReminderTask;
use GlpiPlugin\Ldappwdreminder\Settings;

Session::checkRight('config', UPDATE);

$task = new CronTask();
$hasTask = $task->getFromDBbyName(ReminderTask::class, ReminderTask::TASK_NAME);

if (isset($_POST['save'])) {
    // La verificación CSRF la hace el núcleo antes de cargar este script.
    Settings::save([
        'authldaps_id'   => (int) ($_POST['authldaps_id'] ?? 0),
        'simulation'     => isset($_POST['simulation']) ? 1 : 0,
        'test_login'     => trim((string) ($_POST['test_login'] ?? '')),
        'max_notices'    => max(0, (int) ($_POST['max_notices'] ?? 0)),
        'threshold_mode' => isset($_POST['threshold_mode']) ? 1 : 0,
        'thresholds'     => implode(',', Settings::parseThresholds((string) ($_POST['thresholds'] ?? ''))),
    ]);

    // La ventana de días es el parámetro de la acción automática.
    $window = (int) ($_POST['window'] ?? 0);
    if ($hasTask && $window > 0) {
        $task->update(['id' => $task->getID(), 'param' => $window]);
    }

    Session::addMessageAfterRedirect(__s('Configuration saved', 'ldappwdreminder'));
    Html::back();
}

if (isset($_POST['regenerate'])) {
    $result = Installer::regenerateTemplate(isset($_POST['force']));
    if ($result === Installer::REGENERATE_OK) {
        Session::addMessageAfterRedirect(__s('Template regenerated with the current GLPI theme colors', 'ldappwdreminder'));
    } elseif ($result === Installer::REGENERATE_MODIFIED) {
        Session::addMessageAfterRedirect(
            __s('The template has been edited and was not changed. Tick the overwrite box to replace it.', 'ldappwdreminder'),
            false,
            ERROR
        );
    } else {
        Session::addMessageAfterRedirect(__s('The notification template was not found.', 'ldappwdreminder'), false, ERROR);
    }
    Html::back();
}

$settings = Settings::all();
$window   = $hasTask ? max(1, (int) $task->fields['param']) : ReminderTask::DEFAULT_WINDOW;
$maxThr   = max([0, ...Settings::parseThresholds($settings['thresholds'])]);

Html::header(
    __s('LDAP password reminder', 'ldappwdreminder'),
    '',
    'config',
    'plugins'
);

echo '<div class="container-fluid"><div class="card"><div class="card-header">';
echo '<h3 class="card-title">' . __s('LDAP password reminder', 'ldappwdreminder') . '</h3></div>';
echo '<div class="card-body">';

if ($settings['simulation'] === 1) {
    echo '<div class="alert alert-warning">'
        . __s('Simulation mode is ON: nothing is sent, the task only writes its log.', 'ldappwdreminder')
        . '</div>';
}
if ($settings['threshold_mode'] === 1 && $maxThr >= $window) {
    echo '<div class="alert alert-info">'
        . __s('The window must be the largest threshold plus 1 (days left < window), otherwise the largest threshold fires one day late.', 'ldappwdreminder')
        . '</div>';
}
if (!$hasTask) {
    echo '<div class="alert alert-danger">'
        . __s('The automatic action is not registered. Reinstall the plugin.', 'ldappwdreminder')
        . '</div>';
}

// Sin atributo "action": el POST va a la URL actual. $_SERVER['PHP_SELF'] NO sirve aquí: con el
// front controller de GLPI 11/12 vale "/index.php" y el envío acabaría en un 403.
// Html::closeForm() añade el token CSRF en GLPI 11 y nada en 12 (allí se comprueban las
// cabeceras Sec-Fetch-Site/Origin), así que es correcto en ambas versiones.
echo '<form method="post">';

echo '<div class="mb-3"><label class="form-label">' . __s('LDAP directory', 'ldappwdreminder') . '</label>';
Dropdown::show(AuthLDAP::class, [
    'name'                => 'authldaps_id',
    'value'               => $settings['authldaps_id'],
    'display_emptychoice' => true,
    'emptylabel'          => __('Default LDAP directory', 'ldappwdreminder'),
]);
echo '</div>';

echo '<div class="mb-3"><label class="form-label" for="window">'
    . __s('Warning window (days)', 'ldappwdreminder') . '</label>'
    . '<input class="form-control" type="number" min="1" id="window" name="window" value="' . $window . '">'
    . '<div class="form-text">' . __s('Users are warned when 0 <= days left < window.', 'ldappwdreminder') . '</div></div>';

echo '<div class="mb-3 form-check form-switch"><input class="form-check-input" type="checkbox" id="simulation" name="simulation" value="1"'
    . ($settings['simulation'] === 1 ? ' checked' : '') . '>'
    . '<label class="form-check-label" for="simulation">' . __s('Simulation mode (log only, no notifications)', 'ldappwdreminder') . '</label></div>';

echo '<div class="mb-3"><label class="form-label" for="test_login">' . __s('Test login (only this sAMAccountName)', 'ldappwdreminder') . '</label>'
    . '<input class="form-control" type="text" id="test_login" name="test_login" value="' . htmlescape($settings['test_login']) . '">'
    . '<div class="form-text">' . __s('Leave empty to process every account.', 'ldappwdreminder') . '</div></div>';

echo '<div class="mb-3"><label class="form-label" for="max_notices">' . __s('Maximum notices per run', 'ldappwdreminder') . '</label>'
    . '<input class="form-control" type="number" min="0" id="max_notices" name="max_notices" value="' . $settings['max_notices'] . '">'
    . '<div class="form-text">' . __s('0 = unlimited.', 'ldappwdreminder') . '</div></div>';

echo '<div class="mb-3 form-check form-switch"><input class="form-check-input" type="checkbox" id="threshold_mode" name="threshold_mode" value="1"'
    . ($settings['threshold_mode'] === 1 ? ' checked' : '') . '>'
    . '<label class="form-check-label" for="threshold_mode">' . __s('Warn only at thresholds instead of every day', 'ldappwdreminder') . '</label></div>';

echo '<div class="mb-3"><label class="form-label" for="thresholds">' . __s('Thresholds (days, comma separated)', 'ldappwdreminder') . '</label>'
    . '<input class="form-control" type="text" id="thresholds" name="thresholds" value="' . htmlescape($settings['thresholds']) . '"></div>';

echo '<button class="btn btn-primary" type="submit" name="save" value="1">' . __s('Save') . '</button>';
Html::closeForm();

// Plantilla del correo: se genera con los colores del tema de GLPI que haya al instalar.
echo '<hr class="my-4"><h4>' . __s('Notification template', 'ldappwdreminder') . '</h4>';
echo '<p class="text-muted">'
    . __s('The default template takes its colors from the GLPI theme in use. Regenerate it after changing the theme.', 'ldappwdreminder')
    . '</p>';
echo '<form method="post">';
echo '<div class="mb-3 form-check"><input class="form-check-input" type="checkbox" id="force" name="force" value="1">'
    . '<label class="form-check-label" for="force">' . __s('Overwrite even if the template has been edited', 'ldappwdreminder') . '</label></div>';
echo '<button class="btn btn-secondary" type="submit" name="regenerate" value="1">'
    . __s('Regenerate template with the current theme', 'ldappwdreminder') . '</button>';
Html::closeForm();

echo '</div></div></div>';

Html::footer();
