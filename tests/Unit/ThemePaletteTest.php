<?php

declare(strict_types=1);

namespace GlpiPlugin\Ldappwdreminder\Tests;

use GlpiPlugin\Ldappwdreminder\ThemePalette;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ThemePalette::class)]
final class ThemePaletteTest extends TestCase
{
    /** Fragmento real de css/palettes/_classic.scss de GLPI. */
    private const CLASSIC = ":root[data-glpi-theme=\"classic\"] {\n  --tblr-primary-rgb: 242, 178, 101;\n  --glpi-mainmenu-bg: #98a458;\n}";

    public function testReadsTheAccentAndTheMainMenuColorFromTheThemeScss(): void
    {
        $palette = ThemePalette::fromScss(self::CLASSIC, 'classic');

        self::assertSame('#f2b265', $palette['primary']);
        self::assertSame('#98a458', $palette['header_bg']);
        self::assertSame('#182433', $palette['primary_text'], 'texto oscuro sobre un acento claro');
    }

    public function testAThemeThatDeclaresNothingInheritsTheGlpiBaseColors(): void
    {
        $palette = ThemePalette::fromScss('', 'auror');

        self::assertSame('#fec95c', $palette['primary']);
        self::assertSame('#2f3f64', $palette['header_bg']);
        self::assertSame('#ffffff', $palette['header_text'], 'texto claro sobre una barra oscura');
    }

    public function testShortHexIsExpanded(): void
    {
        self::assertSame('#aabbcc', ThemePalette::normalizeHex('#ABC'));
    }

    public function testContrastPicksTheReadableTextColor(): void
    {
        self::assertSame('#ffffff', ThemePalette::contrastText('#a2291f'));
        self::assertSame('#182433', ThemePalette::contrastText('#fec95c'));
    }
}
