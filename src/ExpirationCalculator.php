<?php

/**
 * Cálculo de caducidad de contraseñas AD a partir de msDS-UserPasswordExpiryTimeComputed.
 *
 * Lógica pura (sin dependencias de GLPI) para poder probarla de forma aislada.
 */

declare(strict_types=1);

namespace GlpiPlugin\Ldappwdreminder;

final class ExpirationCalculator
{
    /** Segundos entre 1601-01-01 (época FILETIME) y 1970-01-01 (época Unix). */
    private const FILETIME_EPOCH_DIFF = 11644473600;

    /** Intervalos de 100 ns por segundo. */
    private const FILETIME_TICKS_PER_SECOND = 10000000;

    /** Valor especial: la contraseña no caduca nunca (0x7FFFFFFFFFFFFFFF). */
    private const NEVER_EXPIRES = '9223372036854775807';

    /**
     * Convierte el valor de msDS-UserPasswordExpiryTimeComputed en timestamp Unix.
     *
     * @param string|int|null $raw Valor crudo devuelto por LDAP (cadena decimal).
     *
     * @return int|null Timestamp Unix, o null si el valor no aporta fecha de caducidad
     *                  (vacío, 0 = debe cambiarla ya, o "no caduca").
     */
    public static function filetimeToUnix(string|int|null $raw): ?int
    {
        if ($raw === null) {
            return null;
        }

        $raw = trim((string) $raw);
        if ($raw === '' || !ctype_digit($raw)) {
            return null;
        }

        // 0 => "debe cambiarla ya": no hay fecha de caducidad futura.
        if ((int) $raw === 0) {
            return null;
        }

        // 0x7FFFFFFFFFFFFFFF (o cualquier valor >= a él) => no caduca.
        // Se compara como cadena normalizada para no depender del tamaño de int.
        $normalized = ltrim($raw, '0');
        if (
            strlen($normalized) > strlen(self::NEVER_EXPIRES)
            || (strlen($normalized) === strlen(self::NEVER_EXPIRES) && strcmp($normalized, self::NEVER_EXPIRES) >= 0)
        ) {
            return null;
        }

        return intdiv((int) $normalized, self::FILETIME_TICKS_PER_SECOND) - self::FILETIME_EPOCH_DIFF;
    }

    /**
     * Días completos que quedan hasta la caducidad (equivale a TimeSpan.Days de PowerShell:
     * trunca hacia cero). Devuelve null si ya ha caducado.
     */
    public static function daysLeft(int $expiresAt, int $now): ?int
    {
        $seconds = $expiresAt - $now;
        if ($seconds < 0) {
            return null;
        }

        return intdiv($seconds, 86400);
    }

    /**
     * Aplica la regla del script original: 0 <= díasRestantes < ventana.
     */
    public static function isInWindow(?int $daysLeft, int $window): bool
    {
        return $daysLeft !== null && $daysLeft >= 0 && $daysLeft < $window;
    }
}
