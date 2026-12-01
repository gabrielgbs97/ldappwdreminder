<?php

/**
 * Configuración del plugin (tabla glpi_configs, contexto "plugin:ldappwdreminder").
 *
 * La ventana de días NO se guarda aquí: es el parámetro de la acción automática
 * (CronTask), que es lo que muestra y edita GLPI en Configurar > Acciones automáticas.
 */

declare(strict_types=1);

namespace GlpiPlugin\Ldappwdreminder;

use AuthLDAP;
use Config;

final class Settings
{
    public const CONTEXT = 'plugin:ldappwdreminder';

    /** Valores por defecto. La simulación arranca activa: nada se envía hasta desactivarla. */
    public const DEFAULTS = [
        'authldaps_id'   => 0,            // 0 = directorio LDAP por defecto de GLPI
        'simulation'     => 1,            // 1 = solo log, sin raiseEvent
        'test_login'     => '',           // si no está vacío, solo se procesa ese sAMAccountName
        'max_notices'    => 0,            // 0 = sin límite por ejecución
        'threshold_mode' => 0,            // 0 = aviso diario en la ventana; 1 = solo en umbrales
        'thresholds'     => '14,7,3,1',   // días, separados por comas (modo umbrales)
    ];

    /**
     * @return array{authldaps_id: int, simulation: int, test_login: string, max_notices: int, threshold_mode: int, thresholds: string}
     */
    public static function all(): array
    {
        $stored = Config::getConfigurationValues(self::CONTEXT);
        $values = array_merge(self::DEFAULTS, $stored);

        return [
            'authldaps_id'   => (int) $values['authldaps_id'],
            'simulation'     => (int) (bool) $values['simulation'],
            'test_login'     => trim((string) $values['test_login']),
            'max_notices'    => max(0, (int) $values['max_notices']),
            'threshold_mode' => (int) (bool) $values['threshold_mode'],
            'thresholds'     => (string) $values['thresholds'],
        ];
    }

    /**
     * @param array<string, scalar> $values
     */
    public static function save(array $values): void
    {
        $clean = [];
        foreach (array_keys(self::DEFAULTS) as $key) {
            if (array_key_exists($key, $values)) {
                $clean[$key] = (string) $values[$key];
            }
        }
        Config::setConfigurationValues(self::CONTEXT, $clean);
    }

    /**
     * Instala los valores por defecto sin pisar los ya existentes.
     */
    public static function installDefaults(): void
    {
        $existing = Config::getConfigurationValues(self::CONTEXT);
        $missing  = [];
        foreach (self::DEFAULTS as $key => $default) {
            if (!array_key_exists($key, $existing)) {
                $missing[$key] = (string) $default;
            }
        }
        if ($missing !== []) {
            Config::setConfigurationValues(self::CONTEXT, $missing);
        }
    }

    /**
     * Umbrales normalizados: enteros > 0, sin duplicados, de menor a mayor.
     *
     * @return list<int>
     */
    public static function parseThresholds(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            if (ctype_digit($part) && (int) $part > 0) {
                $out[(int) $part] = (int) $part;
            }
        }
        sort($out); // sort() reindexa: el resultado es una lista

        return $out;
    }

    /**
     * Directorio LDAP configurado; si es 0, el directorio activo marcado por defecto.
     */
    public static function directory(int $configuredId): ?AuthLDAP
    {
        global $DB;

        $id = $configuredId;
        if ($id <= 0) {
            $row = $DB->request([
                'SELECT' => ['id'],
                'FROM'   => 'glpi_authldaps',
                'WHERE'  => ['is_default' => 1, 'is_active' => 1],
                'LIMIT'  => 1,
            ])->current();
            $id = (int) ($row['id'] ?? 0);
        }
        if ($id <= 0) {
            return null;
        }

        $directory = new AuthLDAP();
        if (!$directory->getFromDB($id) || !(int) $directory->fields['is_active']) {
            return null;
        }

        return $directory;
    }
}
