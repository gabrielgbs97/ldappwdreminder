<?php

/**
 * Instalación y desinstalación del plugin ldappwdreminder.
 */

declare(strict_types=1);

use GlpiPlugin\Ldappwdreminder\Installer;

function plugin_ldappwdreminder_install(): bool
{
    Installer::install();

    return true;
}

function plugin_ldappwdreminder_uninstall(): bool
{
    Installer::uninstall();

    // La notificación y su plantilla NO se borran: pueden haberse personalizado.
    Session::addMessageAfterRedirect(
        'La notificación y la plantilla LDAP password expiration reminder no se han eliminado. '
        . 'Bórrelas manualmente en Configuración, Notificaciones, si ya no las necesita.',
        false,
        INFO
    );

    return true;
}
