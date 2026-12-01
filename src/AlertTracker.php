<?php

/**
 * Registro de avisos enviados en glpi_alerts (itemtype User, tipo Alert::NOTICE).
 *
 * Solo se tocan alertas de usuarios LDAP, que el núcleo de GLPI no usa para
 * la caducidad de contraseñas (sus alertas son para usuarios Auth::DB_GLPI).
 */

declare(strict_types=1);

namespace GlpiPlugin\Ldappwdreminder;

use Alert;
use Auth;
use Glpi\DBAL\QueryExpression;
use User;

final class AlertTracker
{
    /**
     * Timestamps del último aviso, indexados por id de usuario.
     *
     * @param list<int> $userIds
     *
     * @return array<int, int>
     */
    public static function lastAlerts(array $userIds): array
    {
        global $DB;

        $result = [];
        foreach (array_chunk($userIds, 500) as $chunk) {
            // UNIX_TIMESTAMP() lo calcula la BD con su propia zona horaria. Interpretar el texto de
            // la columna con strtotime() dependería de la zona de PHP, que puede diferir entre el
            // proceso web y el CLI (cron) y desplazar el "mismo día" alrededor de medianoche.
            $rows = $DB->request([
                'SELECT' => [
                    'items_id',
                    new QueryExpression('UNIX_TIMESTAMP(' . $DB::quoteName('date') . ')', 'ts'),
                ],
                'FROM'   => Alert::getTable(),
                'WHERE'  => [
                    'itemtype' => User::class,
                    'type'     => Alert::NOTICE,
                    'items_id' => $chunk,
                ],
            ]);
            foreach ($rows as $row) {
                $result[(int) $row['items_id']] = (int) $row['ts'];
            }
        }

        return $result;
    }

    /**
     * Anota un aviso para el usuario (reemplaza el anterior: la clave es única).
     */
    public static function record(int $userId): void
    {
        global $DB;

        $DB->delete(Alert::getTable(), [
            'itemtype' => User::class,
            'items_id' => $userId,
            'type'     => Alert::NOTICE,
        ]);

        (new Alert())->add([
            'itemtype' => User::class,
            'items_id' => $userId,
            'type'     => Alert::NOTICE,
        ]);
    }

    /**
     * Borra todas las alertas de avisos de usuarios LDAP (desinstalación).
     */
    public static function purge(): void
    {
        global $DB;

        $ids = [];
        foreach (
            $DB->request([
                'SELECT' => ['id'],
                'FROM'   => User::getTable(),
                'WHERE'  => ['authtype' => Auth::LDAP],
            ]) as $row
        ) {
            $ids[] = (int) $row['id'];
        }

        foreach (array_chunk($ids, 500) as $chunk) {
            $DB->delete(Alert::getTable(), [
                'itemtype' => User::class,
                'type'     => Alert::NOTICE,
                'items_id' => $chunk,
            ]);
        }
    }
}
