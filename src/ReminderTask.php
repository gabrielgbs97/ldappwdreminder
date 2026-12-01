<?php

/**
 * Acción automática diaria: avisa a los usuarios LDAP cuya contraseña caduca pronto.
 *
 * GLPI resuelve el método como "<itemtype>::cron<nombre>", por lo que la tarea se
 * registra con el nombre de clase completo (con namespace).
 */

declare(strict_types=1);

namespace GlpiPlugin\Ldappwdreminder;

use Auth;
use CronTask;
use NotificationEvent;
use RuntimeException;
use Throwable;
use Toolbox;
use User;

final class ReminderTask
{
    public const TASK_NAME      = 'ldapUserPwdExpiresReminder';
    public const EVENT          = 'ldapUserPwdExpiresReminder';
    public const DEFAULT_WINDOW = 7;

    /**
     * @return array{description?: string, parameter?: string}
     */
    public static function cronInfo(string $name): array
    {
        if ($name !== self::TASK_NAME) {
            return [];
        }

        return [
            'description' => __('Remind LDAP users that their password is about to expire', 'ldappwdreminder'),
            'parameter'   => __('Days before expiration to start warning', 'ldappwdreminder'),
        ];
    }

    /**
     * Punto de entrada de la acción automática.
     *
     * @return int >0 terminada, 0 nada que hacer, <0 parcial (quedan avisos por el límite por ejecución)
     */
    public static function cronLdapUserPwdExpiresReminder(CronTask $task): int
    {
        try {
            return self::run($task);
        } catch (Throwable $e) {
            self::log($task, sprintf('Error: %s', $e->getMessage()));

            return 0;
        }
    }

    private static function run(CronTask $task): int
    {
        $settings = Settings::all();
        $window   = (int) ($task->fields['param'] ?? 0);
        if ($window <= 0) {
            $window = self::DEFAULT_WINDOW;
        }
        $simulation = $settings['simulation'] === 1;
        $maxNotices = $settings['max_notices'];
        $thresholds = $settings['threshold_mode'] === 1 ? Settings::parseThresholds($settings['thresholds']) : [];

        $directory = Settings::directory($settings['authldaps_id']);
        if ($directory === null) {
            throw new RuntimeException('No hay un directorio LDAP activo configurado.');
        }
        $directoryId = (int) $directory->getID();

        if (!$simulation && !self::isNotificationActive()) {
            throw new RuntimeException(
                'No hay ninguna notificación activa para el evento ' . self::EVENT . '. '
                . 'Actívela en Configuración > Notificaciones o use el modo simulación.'
            );
        }

        $glpiUsers = self::loadGlpiUsers($directoryId);
        $lastAlert = AlertTracker::lastAlerts(array_values($glpiUsers));
        $now       = time();

        $stats = [
            'scanned' => 0, 'in_window' => 0, 'notified' => 0, 'simulated' => 0,
            'no_glpi_user' => 0, 'no_email' => 0, 'already' => 0, 'no_expiry' => 0, 'failed' => 0,
        ];
        $partial = false;

        $reader = new LdapReader($directory, $settings['test_login'] !== '' ? $settings['test_login'] : null);
        foreach ($reader->read() as $record) {
            $stats['scanned']++;

            $expiresAt = ExpirationCalculator::filetimeToUnix($record['expiry_raw']);
            if ($expiresAt === null) {
                $stats['no_expiry']++; // 0 (debe cambiarla ya) o "no caduca"
                continue;
            }
            $daysLeft = ExpirationCalculator::daysLeft($expiresAt, $now);
            if (!ExpirationCalculator::isInWindow($daysLeft, $window)) {
                continue; // ya caducada o fuera de la ventana
            }
            $stats['in_window']++;

            $userId = $glpiUsers[strtolower($record['login'])] ?? null;
            if ($userId === null) {
                $stats['no_glpi_user']++;
                $task->log(sprintf('Sin usuario GLPI activo: %s', $record['login']));
                continue;
            }

            $user = new User();
            if (!$user->getFromDB($userId) || trim((string) $user->getDefaultEmail()) === '') {
                $stats['no_email']++;
                $task->log(sprintf('Sin correo en GLPI: %s', $record['login']));
                continue;
            }

            if (!NoticePolicy::shouldNotify($lastAlert[$userId] ?? null, $expiresAt, (int) $daysLeft, $now, $thresholds)) {
                $stats['already']++;
                continue;
            }

            if ($maxNotices > 0 && ($stats['notified'] + $stats['simulated']) >= $maxNotices) {
                $partial = true;
                break;
            }

            if ($simulation) {
                $stats['simulated']++;
                $task->log(sprintf(
                    '[SIMULACIÓN] %s: caduca %s (%d días)',
                    $record['login'],
                    date('Y-m-d H:i', $expiresAt),
                    $daysLeft
                ));
                continue;
            }

            if (self::raise($user, $expiresAt, (int) $daysLeft, $record['login'])) {
                AlertTracker::record($userId);
                $task->addVolume(1);
                $stats['notified']++;
            } else {
                $stats['failed']++;
                $task->log(sprintf('No se pudo enviar el aviso a %s', $record['login']));
            }
        }

        if ($reader->limitExceeded) {
            $task->log('Aviso: el servidor LDAP cortó el resultado por límite de tamaño; active la paginación.');
        }

        self::log($task, sprintf(
            '%sleídos %d, en ventana (%d d) %d, enviados %d, simulados %d, ya avisados %d, '
            . 'sin usuario GLPI %d, sin correo %d, sin caducidad %d, fallidos %d',
            $simulation ? '[SIMULACIÓN] ' : '',
            $stats['scanned'],
            $window,
            $stats['in_window'],
            $stats['notified'],
            $stats['simulated'],
            $stats['already'],
            $stats['no_glpi_user'],
            $stats['no_email'],
            $stats['no_expiry'],
            $stats['failed']
        ));

        if ($partial) {
            return -1;
        }

        return ($stats['notified'] + $stats['simulated']) > 0 ? 1 : 0;
    }

    /**
     * Lanza el evento sobre el propio User.
     *
     * NotificationTargetUser::addDataForTemplate() hace `$events[$event]` con los eventos del
     * núcleo, así que para el nuestro PHP emite "Undefined array key". Es igual en GLPI 11.0.x y
     * 12.0.x. Se silencia solo ese aviso, solo durante esta llamada, y todo lo demás se reenvía al
     * manejador de errores de GLPI. ##user.action## se rellena después en NotificationHooks::addData().
     */
    private static function raise(User $user, int $expiresAt, int $daysLeft, string $login): bool
    {
        $options = [
            'entities_id'              => 0, // como passwordexpires: glpi_users.entities_id es solo una preferencia
            'ldap_password_expiration' => $expiresAt,
            'days_left'                => $daysLeft,
            'ldap_login'               => $login,
        ];

        $previous = null;
        $previous = set_error_handler(
            static function (int $errno, string $errstr, string $errfile = '', int $errline = 0) use (&$previous) {
                if ($errno === E_WARNING && str_contains($errstr, '"' . self::EVENT . '"')) {
                    return true;
                }

                return is_callable($previous) ? $previous($errno, $errstr, $errfile, $errline) : false;
            }
        );

        try {
            return (bool) NotificationEvent::raiseEvent(self::EVENT, $user, $options);
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Usuarios GLPI elegibles del directorio, indexados por nombre en minúsculas.
     *
     * @return array<string, int>
     */
    private static function loadGlpiUsers(int $directoryId): array
    {
        global $DB;

        $users = [];
        $rows  = $DB->request([
            'SELECT' => ['id', 'name'],
            'FROM'   => User::getTable(),
            'WHERE'  => [
                'authtype'   => Auth::LDAP,
                'auths_id'   => $directoryId,
                'is_active'  => 1,
                'is_deleted' => 0,
            ],
        ]);
        foreach ($rows as $row) {
            $users[strtolower((string) $row['name'])] = (int) $row['id'];
        }

        return $users;
    }

    private static function isNotificationActive(): bool
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => 'glpi_notifications',
            'WHERE'  => ['itemtype' => 'User', 'event' => self::EVENT, 'is_active' => 1],
            'LIMIT'  => 1,
        ])->current();

        return $row !== null;
    }

    private static function log(CronTask $task, string $message): void
    {
        $task->log($message);
        Toolbox::logInFile('ldappwdreminder', $message . PHP_EOL);
    }
}
