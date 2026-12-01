<?php

/**
 * Lectura paginada de cuentas AD con su fecha de caducidad de contraseña.
 *
 * Reutiliza la configuración del AuthLDAP de GLPI (servidor, TLS, rootdn con la
 * contraseña descifrada). Toda la conexión la hace AuthLDAP::tryToConnectToServer(),
 * cuya firma y comportamiento son idénticos en GLPI 11.0.x y 12.0.x.
 */

declare(strict_types=1);

namespace GlpiPlugin\Ldappwdreminder;

use AuthLDAP;
use Generator;
use LDAP\Connection;
use LDAP\Result;
use RuntimeException;

final class LdapReader
{
    /** Habilitado (bit 2 = ACCOUNTDISABLE) y sin "la contraseña nunca caduca" (bit 65536). */
    public const BASE_FILTER = '(&(objectClass=user)(objectCategory=person)'
        . '(!(userAccountControl:1.2.840.113556.1.4.803:=2))'
        . '(!(userAccountControl:1.2.840.113556.1.4.803:=65536)))';

    public const ATTRIBUTES = [
        'sAMAccountName',
        'mail',
        'proxyAddresses',
        'pwdLastSet',
        'msDS-UserPasswordExpiryTimeComputed',
    ];

    private const DEFAULT_PAGE_SIZE = 1000;

    /** true si el servidor cortó el resultado por límite de tamaño (sin paginación disponible). */
    public bool $limitExceeded = false;

    public function __construct(
        private readonly AuthLDAP $directory,
        private readonly ?string $onlyLogin = null,
    ) {
    }

    /**
     * Construye el filtro LDAP final, restringido opcionalmente a un sAMAccountName.
     */
    public function buildFilter(): string
    {
        if ($this->onlyLogin === null || $this->onlyLogin === '') {
            return self::BASE_FILTER;
        }

        $escaped = ldap_escape($this->onlyLogin, '', LDAP_ESCAPE_FILTER);

        return '(&' . self::BASE_FILTER . '(sAMAccountName=' . $escaped . '))';
    }

    /**
     * Recorre las cuentas del directorio, página a página.
     *
     * @return Generator<int, array{login: string, mail: string, expiry_raw: ?string}>
     *
     * @throws RuntimeException si no se puede conectar o la búsqueda falla.
     */
    public function read(): Generator
    {
        if (!function_exists('ldap_connect')) {
            throw new RuntimeException('La extensión PHP ldap no está disponible.');
        }

        // GLPI la documenta como Connection|bool: false si falla. Acepta el array de campos de glpi_authldaps.
        $ds = AuthLDAP::tryToConnectToServer($this->directory->fields, '', '');
        if (!$ds instanceof Connection) {
            throw new RuntimeException(sprintf(
                'No se pudo conectar al directorio LDAP "%s" (id %d).',
                (string) ($this->directory->fields['name'] ?? ''),
                (int) $this->directory->getID()
            ));
        }

        try {
            $baseDn   = (string) $this->directory->fields['basedn'];
            $filter   = $this->buildFilter();
            $paged    = AuthLDAP::isLdapPageSizeAvailable($this->directory);
            $pageSize = (int) ($this->directory->fields['pagesize'] ?? 0);
            if ($pageSize <= 0) {
                $pageSize = self::DEFAULT_PAGE_SIZE;
            }

            $cookie = '';
            do {
                if ($paged) {
                    $controls = [[
                        'oid'        => LDAP_CONTROL_PAGEDRESULTS,
                        'iscritical' => true,
                        'value'      => ['size' => $pageSize, 'cookie' => $cookie],
                    ]];
                    $sr = @ldap_search($ds, $baseDn, $filter, self::ATTRIBUTES, 0, -1, -1, LDAP_DEREF_NEVER, $controls);
                    if (
                        !$sr instanceof Result
                        || @ldap_parse_result($ds, $sr, $errcode, $matcheddn, $errmsg, $referrals, $controls) === false
                    ) {
                        throw new RuntimeException($this->searchError($ds, $baseDn, $filter));
                    }
                    $cookie = (string) ($controls[LDAP_CONTROL_PAGEDRESULTS]['value']['cookie'] ?? '');
                } else {
                    $sr = @ldap_search($ds, $baseDn, $filter, self::ATTRIBUTES);
                    if (!$sr instanceof Result) {
                        throw new RuntimeException($this->searchError($ds, $baseDn, $filter));
                    }
                    // 4 = LDAP_SIZELIMIT_EXCEEDED (OpenLDAP), 11 = idem (AD/otros).
                    if (in_array(ldap_errno($ds), [4, 11], true)) {
                        $this->limitExceeded = true;
                    }
                }

                $entries = ldap_get_entries($ds, $sr);
                if ($entries === false) {
                    throw new RuntimeException($this->searchError($ds, $baseDn, $filter));
                }
                $count = (int) $entries['count'];
                for ($i = 0; $i < $count; $i++) {
                    $entry  = $entries[$i] ?? null;
                    $record = is_array($entry) ? self::parseEntry($entry) : null;
                    if ($record !== null) {
                        yield $record;
                    }
                }
            } while ($paged && $cookie !== '');
        } finally {
            @ldap_unbind($ds);
        }
    }

    /**
     * Convierte una entrada de ldap_get_entries() (atributos en minúsculas) en un registro plano.
     *
     * @param array<mixed> $entry
     *
     * @return array{login: string, mail: string, expiry_raw: ?string}|null
     */
    public static function parseEntry(array $entry): ?array
    {
        $login = self::firstValue($entry, 'samaccountname');
        if ($login === null || $login === '') {
            return null;
        }

        $mail = self::firstValue($entry, 'mail') ?? '';
        if ($mail === '') {
            $mail = self::primarySmtp($entry['proxyaddresses'] ?? []);
        }

        return [
            'login'      => $login,
            'mail'       => $mail,
            'expiry_raw' => self::firstValue($entry, 'msds-userpasswordexpirytimecomputed'),
        ];
    }

    /**
     * Dirección SMTP principal de proxyAddresses ("SMTP:" en mayúsculas; las "smtp:" son alias).
     *
     * @param array<mixed> $proxyAddresses
     */
    public static function primarySmtp(array $proxyAddresses): string
    {
        $count = (int) ($proxyAddresses['count'] ?? 0);
        for ($i = 0; $i < $count; $i++) {
            $value = (string) ($proxyAddresses[$i] ?? '');
            if (str_starts_with($value, 'SMTP:')) {
                return substr($value, 5);
            }
        }

        return '';
    }

    /**
     * @param array<mixed> $entry
     */
    private static function firstValue(array $entry, string $attribute): ?string
    {
        if (!isset($entry[$attribute]) || !is_array($entry[$attribute]) || ($entry[$attribute]['count'] ?? 0) < 1) {
            return null;
        }

        return (string) $entry[$attribute][0];
    }

    private function searchError(Connection $ds, string $baseDn, string $filter): string
    {
        return sprintf(
            'La búsqueda LDAP falló (base "%s", filtro "%s"): %s',
            $baseDn,
            $filter,
            ldap_error($ds)
        );
    }
}
