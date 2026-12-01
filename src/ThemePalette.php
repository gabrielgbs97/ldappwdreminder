<?php

/**
 * Paleta de colores del tema de GLPI en uso, resuelta a hex para usarla en correos.
 *
 * Los correos no admiten variables CSS, y GLPI no ofrece ninguna API que devuelva los colores
 * de un tema. Se lee el SCSS del tema activo (css/palettes/_<tema>.scss o un tema propio de
 * GLPI_THEMES_DIR) y se extraen dos valores declarados ahí:
 *   --tblr-primary-rgb  color de acento (r,g,b)
 *   --glpi-mainmenu-bg  color de la barra principal (#hex)
 * Lo que un tema no declara hereda de css/includes/_base.scss (valores de FALLBACK).
 *
 * El tema activo se obtiene con ThemeManager::getCurrentTheme(), idéntico en GLPI 11 y 12. En CLI
 * (cron) GLPI copia a la sesión la paleta global del administrador, así que también funciona.
 */

declare(strict_types=1);

namespace GlpiPlugin\Ldappwdreminder;

use Glpi\UI\ThemeManager;
use Throwable;

final class ThemePalette
{
    /** Valores base de GLPI (tema "auror"): _base.scss. */
    public const FALLBACK_PRIMARY     = '#fec95c';
    public const FALLBACK_HEADER_BG   = '#2f3f64';

    /** Tabler (modo claro): los correos siempre se dibujan sobre fondo claro, aunque el tema sea oscuro. */
    private const BODY_BG = '#f5f7fb';
    private const SURFACE = '#ffffff';
    private const TEXT    = '#182433';
    private const MUTED   = '#667382';
    private const BORDER  = '#dce1e7';

    /**
     * Paleta del tema que usa GLPI ahora mismo.
     *
     * @return array{theme: string, primary: string, primary_text: string, header_bg: string, header_text: string,
     *               body_bg: string, surface: string, text: string, muted: string, border: string}
     */
    public static function current(): array
    {
        try {
            $theme = ThemeManager::getInstance()->getCurrentTheme();
            $key   = $theme->getKey();

            $scss = '';
            foreach ([$theme->getPath(false), GLPI_ROOT . '/css/palettes/_' . $key . '.scss'] as $file) {
                if (is_readable($file)) {
                    $scss = (string) file_get_contents($file);
                    break;
                }
            }

            return self::fromScss($scss, $key);
        } catch (Throwable) {
            return self::fromScss('', 'auror');
        }
    }

    /**
     * Construye la paleta a partir del texto SCSS de un tema (lógica pura, sin GLPI).
     *
     * @return array{theme: string, primary: string, primary_text: string, header_bg: string, header_text: string,
     *               body_bg: string, surface: string, text: string, muted: string, border: string}
     */
    public static function fromScss(string $scss, string $themeKey = ''): array
    {
        $primary = self::FALLBACK_PRIMARY;
        if (preg_match('/--tblr-primary-rgb\s*:\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})/', $scss, $m) === 1) {
            $primary = self::rgbToHex((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        $header = self::FALLBACK_HEADER_BG;
        if (preg_match('/--glpi-mainmenu-bg\s*:\s*(#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?)\b/', $scss, $m) === 1) {
            $header = self::normalizeHex($m[1]);
        }

        return [
            'theme'        => $themeKey,
            'primary'      => $primary,
            'primary_text' => self::contrastText($primary),
            'header_bg'    => $header,
            'header_text'  => self::contrastText($header),
            'body_bg'      => self::BODY_BG,
            'surface'      => self::SURFACE,
            'text'         => self::TEXT,
            'muted'        => self::MUTED,
            'border'       => self::BORDER,
        ];
    }

    public static function rgbToHex(int $r, int $g, int $b): string
    {
        return sprintf('#%02x%02x%02x', min(255, max(0, $r)), min(255, max(0, $g)), min(255, max(0, $b)));
    }

    /**
     * "#abc" => "#aabbcc", y todo en minúsculas.
     */
    public static function normalizeHex(string $hex): string
    {
        $hex = strtolower(ltrim($hex, '#'));
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        return '#' . $hex;
    }

    /**
     * Color de texto (blanco o casi negro) con mejor contraste sobre el fondo dado (WCAG).
     */
    public static function contrastText(string $backgroundHex): string
    {
        $light = '#ffffff';
        $dark  = '#182433';

        return self::contrast($backgroundHex, $light) >= self::contrast($backgroundHex, $dark) ? $light : $dark;
    }

    private static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $hex = ltrim(self::normalizeHex($hex), '#');
        $rgb = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
        foreach ($rgb as $i => $c) {
            $c       = $c / 255;
            $rgb[$i] = $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2];
    }
}
