<?php

/**
 * Genera la plantilla de notificación (asunto, HTML y texto) con la paleta del tema de GLPI.
 *
 * Diseño: tarjeta clara centrada sobre fondo de página, con barra superior del color del menú
 * principal y un recuadro de datos con borde de acento, como las tarjetas de GLPI (Tabler).
 * Todo el CSS va en línea y con tablas, porque los clientes de correo no admiten variables CSS.
 *
 * Lógica pura (recibe la paleta), sin dependencias de GLPI.
 */

declare(strict_types=1);

namespace GlpiPlugin\Ldappwdreminder;

final class TemplateBuilder
{
    /** Marca invisible para reconocer las plantillas generadas por el plugin. */
    public const MARKER = '<!-- ldappwdreminder:template v1 -->';

    public const FALLBACK_LANGUAGE = 'en_GB';

    private const STRINGS = [
        'ca_ES' => [
            'subject' => 'Avís de caducitat de la contrasenya',
            'title'   => 'La contrasenya caduca aviat',
            'hello'   => 'Hola, ##user.name##:',
            'intro'   => 'La contrasenya del vostre compte està a punt de caducar. Canvieu-la abans de la data indicada per evitar interrupcions del servei.',
            'account' => 'Compte',
            'expires' => 'Data de caducitat',
            'days'    => 'Dies restants',
            'help'    => 'Si no podeu canviar la contrasenya o teniu cap dubte, poseu-vos en contacte amb el servei d\'informàtica.',
            'footer'  => 'Missatge automàtic. No responeu a aquest correu.',
        ],
        'es_ES' => [
            'subject' => 'Aviso de caducidad de la contraseña',
            'title'   => 'La contraseña caduca pronto',
            'hello'   => 'Hola, ##user.name##:',
            'intro'   => 'La contraseña de su cuenta está a punto de caducar. Cámbiela antes de la fecha indicada para evitar interrupciones del servicio.',
            'account' => 'Cuenta',
            'expires' => 'Fecha de caducidad',
            'days'    => 'Días restantes',
            'help'    => 'Si no puede cambiar la contraseña o tiene cualquier duda, póngase en contacto con el servicio de informática.',
            'footer'  => 'Mensaje automático. No responda a este correo.',
        ],
        'en_GB' => [
            'subject' => 'Password expiration notice',
            'title'   => 'Your password expires soon',
            'hello'   => 'Hello, ##user.name##:',
            'intro'   => 'The password of your account is about to expire. Change it before the date shown below to avoid any interruption of service.',
            'account' => 'Account',
            'expires' => 'Expiration date',
            'days'    => 'Days left',
            'help'    => 'If you cannot change your password or have any question, please contact the IT support service.',
            'footer'  => 'Automatic message. Please do not reply to this email.',
        ],
    ];

    /**
     * @return list<string> Códigos de idioma para los que hay texto.
     */
    public static function languages(): array
    {
        return array_keys(self::STRINGS);
    }

    /**
     * Idioma para la fila por defecto de la plantilla (language = ''): el de la instancia si hay
     * texto para él, y si no inglés.
     */
    public static function pickLanguage(string $instanceLanguage): string
    {
        return isset(self::STRINGS[$instanceLanguage]) ? $instanceLanguage : self::FALLBACK_LANGUAGE;
    }

    /**
     * @param array<string, string> $palette Resultado de ThemePalette::current()/fromScss().
     *
     * @return array{subject: string, html: string, text: string}
     */
    public static function build(string $language, array $palette): array
    {
        $s = self::STRINGS[$language] ?? self::STRINGS[self::FALLBACK_LANGUAGE];
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";

        $row = static function (string $label, string $value) use ($e, $palette): string {
            return '<tr>'
                . '<td style="padding:6px 16px 6px 0;color:' . $palette['muted'] . ';font-size:13px;white-space:nowrap;vertical-align:top;">' . $e($label) . '</td>'
                . '<td style="padding:6px 0;font-size:15px;font-weight:600;vertical-align:top;">' . $value . '</td>'
                . '</tr>';
        };

        $html = self::MARKER . "\n"
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;background:' . $palette['body_bg'] . ';">'
            . '<tr><td align="center" style="padding:24px 12px;">'
            . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:100%;border-collapse:separate;border-spacing:0;background:' . $palette['surface'] . ';border:1px solid ' . $palette['border'] . ';border-radius:4px;text-align:left;font-family:' . $font . ';font-size:15px;line-height:1.5;color:' . $palette['text'] . ';">'
            // Barra superior: color del menú principal del tema.
            . '<tr><td style="padding:14px 24px;background:' . $palette['header_bg'] . ';color:' . $palette['header_text'] . ';font-size:14px;font-weight:600;border-radius:3px 3px 0 0;">' . $e($s['subject']) . '</td></tr>'
            . '<tr><td style="padding:24px;">'
            . '<h1 style="margin:0 0 16px 0;font-size:20px;line-height:1.3;font-weight:600;color:' . $palette['text'] . ';">' . $e($s['title']) . '</h1>'
            . '<p style="margin:0 0 12px 0;">' . $s['hello'] . '</p>'
            . '<p style="margin:0 0 16px 0;">' . $e($s['intro']) . '</p>'
            // Recuadro de datos con borde de acento (color primario del tema).
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;border-spacing:0;background:' . $palette['body_bg'] . ';border:1px solid ' . $palette['border'] . ';border-left:4px solid ' . $palette['primary'] . ';border-radius:4px;margin:0 0 16px 0;">'
            . '<tr><td style="padding:10px 16px;"><table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">'
            . $row($s['account'], '##user.ldap.login##')
            . $row($s['expires'], '##user.ldap.password.expiration.date##')
            . $row($s['days'], '##user.ldap.password.days_left##')
            . '</table></td></tr></table>'
            . '<p style="margin:0;">' . $e($s['help']) . '</p>'
            . '</td></tr>'
            . '<tr><td style="padding:12px 24px;border-top:1px solid ' . $palette['border'] . ';color:' . $palette['muted'] . ';font-size:12px;">' . $e($s['footer']) . '</td></tr>'
            . '</table></td></tr></table>';

        $text = $s['title'] . "\n\n"
            . $s['hello'] . "\n\n"
            . $s['intro'] . "\n\n"
            . $s['account'] . ': ##user.ldap.login##' . "\n"
            . $s['expires'] . ': ##user.ldap.password.expiration.date##' . "\n"
            . $s['days'] . ': ##user.ldap.password.days_left##' . "\n\n"
            . $s['help'] . "\n\n--\n"
            . $s['footer'] . "\n";

        return ['subject' => $s['subject'], 'html' => $html, 'text' => $text];
    }
}
