<?php

/**
 * Plugin ldappwdreminder: aviso de caducidad de contraseña para usuarios LDAP/AD.
 *
 * Compatible con GLPI 11.0.x y 12.0.x. Mínimo PHP 8.2.
 */

declare(strict_types=1);

use Glpi\Plugin\Hooks;
use GlpiPlugin\Ldappwdreminder\NotificationHooks;

define('LDAPPWDREMINDER_VERSION', '1.0.0');
define('LDAPPWDREMINDER_MIN_GLPI', '11.0.0');
// checkGlpiVersion() compara con "<": 12.0.99 admite todas las 12.0.x.
define('LDAPPWDREMINDER_MAX_GLPI', '12.0.99');
define('LDAPPWDREMINDER_MIN_PHP', '8.2');

/**
 * Inicialización del plugin (hooks).
 */
function plugin_init_ldappwdreminder(): void
{
    global $PLUGIN_HOOKS;

    // Hooks::CSRF_COMPLIANT existe (obsoleta) en GLPI 11 y se eliminó en 12: no se usa.

    // El registro se indexa por la CLASE DEL TARGET que ejecuta el hook, no por el item.
    // Hooks::ITEM_GET_DATA vale 'item_get_datas' (plural) en 11 y 12.
    $PLUGIN_HOOKS[Hooks::ITEM_GET_EVENTS]['ldappwdreminder'] = [
        NotificationTargetUser::class => [NotificationHooks::class, 'addEvents'],
    ];
    $PLUGIN_HOOKS[Hooks::ITEM_GET_DATA]['ldappwdreminder'] = [
        NotificationTargetUser::class => [NotificationHooks::class, 'addData'],
    ];

    $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['ldappwdreminder'] = 'front/config.php';
}

/**
 * @return array<string, mixed>
 */
function plugin_version_ldappwdreminder(): array
{
    return [
        'name'         => 'LDAP password reminder',
        'version'      => LDAPPWDREMINDER_VERSION,
        'author'       => 'Parlament de les Illes Balears',
        'license'      => 'GPLv3+',
        'homepage'     => '',
        'requirements' => [
            'glpi' => [
                'min' => LDAPPWDREMINDER_MIN_GLPI,
                'max' => LDAPPWDREMINDER_MAX_GLPI,
            ],
            'php'  => [
                'min'  => LDAPPWDREMINDER_MIN_PHP,
                // La clave de Plugin::checkVersions() es "exts" (no "extensions").
                'exts' => [
                    'ldap' => ['required' => true],
                ],
            ],
        ],
    ];
}
