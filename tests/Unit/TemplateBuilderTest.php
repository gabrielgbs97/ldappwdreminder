<?php

declare(strict_types=1);

namespace GlpiPlugin\Ldappwdreminder\Tests;

use GlpiPlugin\Ldappwdreminder\TemplateBuilder;
use GlpiPlugin\Ldappwdreminder\ThemePalette;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TemplateBuilder::class)]
final class TemplateBuilderTest extends TestCase
{
    private const CLASSIC = "--tblr-primary-rgb: 242, 178, 101;\n--glpi-mainmenu-bg: #98a458;";

    /**
     * @return array<string, array{string}>
     */
    public static function languages(): array
    {
        $cases = [];
        foreach (TemplateBuilder::languages() as $language) {
            $cases[$language] = [$language];
        }

        return $cases;
    }

    #[DataProvider('languages')]
    public function testEveryLanguageCarriesTheNotificationTags(string $language): void
    {
        $built = TemplateBuilder::build($language, ThemePalette::fromScss(self::CLASSIC, 'classic'));

        foreach (['##user.name##', '##user.ldap.login##', '##user.ldap.password.expiration.date##', '##user.ldap.password.days_left##'] as $tag) {
            self::assertStringContainsString($tag, $built['html'], "HTML sin $tag");
        }
        self::assertStringContainsString('##user.ldap.password.expiration.date##', $built['text']);
    }

    #[DataProvider('languages')]
    public function testTheHtmlUsesTheThemeColorsAsPlainHex(string $language): void
    {
        $html = TemplateBuilder::build($language, ThemePalette::fromScss(self::CLASSIC, 'classic'))['html'];

        self::assertStringStartsWith(TemplateBuilder::MARKER, $html);
        self::assertStringContainsString('border-left:4px solid #f2b265', $html, 'acento del tema');
        self::assertStringContainsString('background:#98a458', $html, 'barra del tema');
        self::assertStringNotContainsString('var(--', $html, 'los correos no admiten variables CSS');
        self::assertStringNotContainsString('{{', $html, 'marcador sin resolver');
    }

    public function testItDoesNotMentionTheLocalAccountLock(): void
    {
        $html = TemplateBuilder::build('ca_ES', ThemePalette::fromScss(self::CLASSIC, 'classic'))['html'];

        self::assertStringNotContainsString('account.lock', $html);
    }

    public function testPickLanguage(): void
    {
        self::assertSame('es_ES', TemplateBuilder::pickLanguage('es_ES'));
        self::assertSame('en_GB', TemplateBuilder::pickLanguage('fr_FR'));
    }

    public function testAnUnknownLanguageFallsBackToEnglish(): void
    {
        $palette = ThemePalette::fromScss(self::CLASSIC, 'classic');

        self::assertSame(
            TemplateBuilder::build('en_GB', $palette)['subject'],
            TemplateBuilder::build('xx_XX', $palette)['subject']
        );
    }
}
