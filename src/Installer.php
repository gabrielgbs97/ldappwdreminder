<?php

/**
 * Instalación y desinstalación del plugin.
 *
 * La plantilla y la notificación se crean con $DB->insert() (existe con la misma firma en
 * GLPI 11 y 12; DBmysql::insertOrDie() solo existe en 11) y la notificación queda INACTIVA.
 * La plantilla se genera con los colores del tema de GLPI en uso (ThemePalette).
 */

declare(strict_types=1);

namespace GlpiPlugin\Ldappwdreminder;

use Config;
use CronTask;
use Notification;
use Throwable;

final class Installer
{
    public const TEMPLATE_NAME     = 'LDAP password expiration reminder';
    public const NOTIFICATION_NAME = 'LDAP password expiration reminder';

    /** Clave de glpi_configs con el hash del contenido generado, para detectar ediciones manuales. */
    private const HASH_KEY = 'template_hash';

    public const REGENERATE_OK       = 'ok';
    public const REGENERATE_MISSING  = 'missing';
    public const REGENERATE_MODIFIED = 'modified';

    public static function install(): void
    {
        Settings::installDefaults();

        // Modo EXTERNO (CLI) explícito, como la tarea equivalente del núcleo (passwordexpiration).
        // Medido en las imágenes oficiales ghcr.io/glpi-project/glpi 11.0.13 y 12.0.2: su worker
        // lanza cada minuto solo las tareas externas, y NO define GLPI_SYSTEM_CRON, así que si se
        // dejara el modo por defecto de CronTask::register() (interno) el worker nunca la ejecutaría.
        // allowmode incluye ambos modos: se puede pasar a modo GLPI (web) en Acciones automáticas,
        // y "front/cron.php --force <tarea>" funciona siempre.
        CronTask::register(
            ReminderTask::class,
            ReminderTask::TASK_NAME,
            DAY_TIMESTAMP,
            [
                'comment' => 'Warns LDAP users whose password is about to expire',
                'param'   => ReminderTask::DEFAULT_WINDOW,
                'state'   => CronTask::STATE_WAITING,
                'mode'    => CronTask::MODE_EXTERNAL,
            ]
        );

        self::createNotification();
    }

    /**
     * Borra tarea, alertas y configuración. Las notificaciones y plantillas NO se borran.
     */
    public static function uninstall(): void
    {
        global $DB;

        CronTask::unregister('ldappwdreminder');
        AlertTracker::purge();
        $DB->delete('glpi_configs', ['context' => Settings::CONTEXT]);
    }

    /**
     * Vuelve a generar el contenido de la plantilla con la paleta del tema actual de GLPI.
     *
     * Si el contenido en la base de datos ya no coincide con lo que generó el plugin (alguien lo
     * ha editado), no se toca salvo que $force sea true.
     *
     * @return self::REGENERATE_*
     */
    public static function regenerateTemplate(bool $force = false): string
    {
        global $DB;

        $templateId = self::findTemplateId();
        if ($templateId === null) {
            return self::REGENERATE_MISSING;
        }

        $rows = self::translationRows($templateId);
        if (!$force) {
            $stored = (string) (Config::getConfigurationValues(Settings::CONTEXT, [self::HASH_KEY])[self::HASH_KEY] ?? '');
            if ($stored === '' || $stored !== self::hashOf($rows)) {
                return self::REGENERATE_MODIFIED;
            }
        }

        $palette = ThemePalette::current();
        $built   = [];
        foreach ($rows as $row) {
            $language = (string) $row['language'];
            // La fila por defecto ('') guarda el idioma que se eligió al instalar: se detecta por contenido.
            $source = $language !== '' ? $language : self::languageOfDefaultRow($row);
            $new    = TemplateBuilder::build($source, $palette);
            $DB->update('glpi_notificationtemplatetranslations', [
                'subject'      => $new['subject'],
                'content_text' => $new['text'],
                'content_html' => $new['html'],
            ], ['id' => (int) $row['id']]);
            $built[(int) $row['id']] = ['language' => $language, 'content_html' => $new['html']];
        }

        Config::setConfigurationValues(Settings::CONTEXT, [self::HASH_KEY => self::hashOf($built)]);

        return self::REGENERATE_OK;
    }

    /**
     * Crea la plantilla y la notificación (inactiva) si todavía no existen.
     */
    private static function createNotification(): void
    {
        global $DB;

        $exists = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => 'glpi_notifications',
            'WHERE'  => ['itemtype' => 'User', 'event' => ReminderTask::EVENT],
            'LIMIT'  => 1,
        ])->current();
        if ($exists !== null) {
            return;
        }

        $DB->beginTransaction();
        try {
            self::insertNotificationRows();
            $DB->commit();
        } catch (Throwable $e) {
            $DB->rollBack();
            throw $e;
        }
    }

    private static function insertNotificationRows(): void
    {
        global $CFG_GLPI, $DB;

        $now     = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $palette = ThemePalette::current();

        $DB->insert('glpi_notificationtemplates', [
            'name'          => self::TEMPLATE_NAME,
            'itemtype'      => 'User',
            'css'           => '',
            'date_mod'      => $now,
            'date_creation' => $now,
        ]);
        $templateId = (int) $DB->insertId();

        // Una fila por idioma con texto, y la fila por defecto ('') en el idioma de la instancia.
        $defaultLanguage = TemplateBuilder::pickLanguage((string) ($CFG_GLPI['language'] ?? ''));
        $languages       = ['' => $defaultLanguage];
        foreach (TemplateBuilder::languages() as $language) {
            $languages[$language] = $language;
        }

        $inserted = [];
        foreach ($languages as $column => $source) {
            $built = TemplateBuilder::build($source, $palette);
            $DB->insert('glpi_notificationtemplatetranslations', [
                'notificationtemplates_id' => $templateId,
                'language'                 => $column,
                'subject'                  => $built['subject'],
                'content_text'             => $built['text'],
                'content_html'             => $built['html'],
            ]);
            $inserted[(int) $DB->insertId()] = ['language' => $column, 'content_html' => $built['html']];
        }
        Config::setConfigurationValues(Settings::CONTEXT, [self::HASH_KEY => self::hashOf($inserted)]);

        $DB->insert('glpi_notifications', [
            'name'          => self::NOTIFICATION_NAME,
            'entities_id'   => 0,
            'itemtype'      => 'User',
            'event'         => ReminderTask::EVENT,
            'comment'       => 'Created by the ldappwdreminder plugin. Inactive by default: review it and activate it.',
            'is_recursive'  => 1,
            'is_active'     => 0,
            'date_mod'      => $now,
            'date_creation' => $now,
        ]);
        $notificationId = (int) $DB->insertId();

        $DB->insert('glpi_notifications_notificationtemplates', [
            'notifications_id'         => $notificationId,
            'mode'                     => 'mailing',
            'notificationtemplates_id' => $templateId,
        ]);

        // Destinatario: el propio usuario (items_id = Notification::USER, type = Notification::USER_TYPE).
        $DB->insert('glpi_notificationtargets', [
            'items_id'         => Notification::USER,
            'type'             => Notification::USER_TYPE,
            'notifications_id' => $notificationId,
        ]);
    }

    private static function findTemplateId(): ?int
    {
        global $DB;

        $row = $DB->request([
            'SELECT' => ['id'],
            'FROM'   => 'glpi_notificationtemplates',
            'WHERE'  => ['itemtype' => 'User', 'name' => self::TEMPLATE_NAME],
            'LIMIT'  => 1,
        ])->current();

        return $row === null ? null : (int) $row['id'];
    }

    /**
     * @return array<int, array<string, mixed>> Filas de traducción indexadas por id.
     */
    private static function translationRows(int $templateId): array
    {
        global $DB;

        $rows = [];
        foreach (
            $DB->request([
                'FROM'  => 'glpi_notificationtemplatetranslations',
                'WHERE' => ['notificationtemplates_id' => $templateId],
            ]) as $row
        ) {
            $rows[(int) $row['id']] = $row;
        }

        return $rows;
    }

    /**
     * Hash estable del contenido HTML por idioma.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    private static function hashOf(array $rows): string
    {
        $byLanguage = [];
        foreach ($rows as $row) {
            $byLanguage[(string) $row['language']] = (string) $row['content_html'];
        }
        ksort($byLanguage);

        return hash('sha256', json_encode($byLanguage, JSON_THROW_ON_ERROR));
    }

    /**
     * Idioma de la fila por defecto: el de la fila con idéntico asunto (la instalación la crea como copia).
     *
     * @param array<string, mixed> $defaultRow
     */
    private static function languageOfDefaultRow(array $defaultRow): string
    {
        foreach (TemplateBuilder::languages() as $language) {
            if (TemplateBuilder::build($language, ThemePalette::fromScss(''))['subject'] === (string) $defaultRow['subject']) {
                return $language;
            }
        }

        return TemplateBuilder::FALLBACK_LANGUAGE;
    }
}
