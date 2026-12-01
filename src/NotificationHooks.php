<?php

/**
 * Callbacks de los hooks ITEM_GET_EVENTS e ITEM_GET_DATA, registrados sobre
 * NotificationTargetUser (la clave del registro es la clase del target, no el item).
 *
 * Etiquetas de plantilla que aporta el plugin (no salen en la lista del editor
 * porque NotificationTargetUser::getTags() no tiene hook, pero se sustituyen igual):
 *   ##user.ldap.password.expiration.date##   fecha y hora de caducidad
 *   ##user.ldap.password.days_left##         días completos restantes
 *   ##user.ldap.login##                      sAMAccountName
 */

declare(strict_types=1);

namespace GlpiPlugin\Ldappwdreminder;

use CommonDBTM;
use Html;
use NotificationTarget;

final class NotificationHooks
{
    /**
     * Hooks::ITEM_GET_EVENTS: añade el evento a los que ofrece el target del usuario.
     *
     * @param NotificationTarget<CommonDBTM> $target
     */
    public static function addEvents(NotificationTarget $target): void
    {
        $target->events[ReminderTask::EVENT] = self::eventLabel();
    }

    /**
     * Hooks::ITEM_GET_DATA: rellena las etiquetas del evento a partir de las opciones de raiseEvent.
     *
     * $target->options existe en 11.0.x (propiedad sin tipo) y en 12.0.x (array tipado).
     *
     * @param NotificationTarget<CommonDBTM> $target
     */
    public static function addData(NotificationTarget $target): void
    {
        if ($target->raiseevent !== ReminderTask::EVENT) {
            return;
        }

        // El PHPDoc de GLPI describe $options con solo las claves del núcleo (_old_user, sendprivate...),
        // pero raiseEvent() entrega tal cual lo que se le pasó, incluidas las del plugin.
        /** @var array<string, mixed> $options */
        $options   = $target->options;
        $expiresAt = (int) ($options['ldap_password_expiration'] ?? 0);

        // NotificationTargetUser::addDataForTemplate() lo deja vacío para eventos que no son suyos.
        $target->data['##user.action##'] = self::eventLabel();

        $target->data['##user.ldap.password.expiration.date##'] = $expiresAt > 0
            ? (string) Html::convDateTime(date('Y-m-d H:i:s', $expiresAt))
            : '';
        $target->data['##user.ldap.password.days_left##'] = (string) (int) ($options['days_left'] ?? 0);
        $target->data['##user.ldap.login##']              = (string) ($options['ldap_login'] ?? '');
    }

    private static function eventLabel(): string
    {
        return __('LDAP password expiration reminder', 'ldappwdreminder');
    }
}
