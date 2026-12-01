<?php

/**
 * Política anti-duplicados: decide si hay que avisar a un usuario hoy.
 *
 * Lógica pura (sin GLPI ni BD) para poder probarla de forma aislada. La única
 * memoria es la fecha del último aviso (glpi_alerts.date).
 */

declare(strict_types=1);

namespace GlpiPlugin\Ldappwdreminder;

final class NoticePolicy
{
    private const DAY = 86400;

    /**
     * @param int|null  $lastAlertAt   Timestamp del último aviso, o null si nunca se avisó.
     * @param int       $expiresAt     Timestamp de caducidad actual de la contraseña.
     * @param int       $daysLeft      Días completos restantes (ya dentro de la ventana).
     * @param int       $now           Timestamp actual.
     * @param list<int> $thresholds    Umbrales en días (orden ascendente). Vacío = modo diario.
     */
    public static function shouldNotify(
        ?int $lastAlertAt,
        int $expiresAt,
        int $daysLeft,
        int $now,
        array $thresholds = [],
    ): bool {
        // Nunca dos avisos el mismo día natural, aunque la tarea se lance varias veces.
        if ($lastAlertAt !== null && date('Y-m-d', $lastAlertAt) === date('Y-m-d', $now)) {
            return false;
        }

        if ($lastAlertAt === null || $thresholds === []) {
            return $thresholds === [] || self::bucket($daysLeft, $thresholds) !== null;
        }

        $bucketNow = self::bucket($daysLeft, $thresholds);
        if ($bucketNow === null) {
            return false; // aún por encima del umbral mayor
        }

        // Días que quedaban cuando se envió el último aviso, respecto a la caducidad actual.
        $daysAtAlert = intdiv(max(0, $expiresAt - $lastAlertAt), self::DAY);
        $bucketThen  = self::bucket($daysAtAlert, $thresholds);
        if ($bucketThen === null) {
            return true; // el aviso previo es de un ciclo anterior (la contraseña se renovó)
        }

        return $bucketNow < $bucketThen;
    }

    /**
     * Umbral al que pertenece un número de días: el menor umbral t tal que días <= t.
     *
     * @param list<int> $thresholds Orden ascendente.
     */
    public static function bucket(int $days, array $thresholds): ?int
    {
        foreach ($thresholds as $threshold) {
            if ($days <= $threshold) {
                return $threshold;
            }
        }

        return null;
    }
}
