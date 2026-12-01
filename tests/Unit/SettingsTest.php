<?php

declare(strict_types=1);

namespace GlpiPlugin\Ldappwdreminder\Tests;

use GlpiPlugin\Ldappwdreminder\Settings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Settings::class)]
final class SettingsTest extends TestCase
{
    public function testThresholdsAreNormalized(): void
    {
        // Separadores mixtos, duplicados, ceros y basura: solo enteros > 0, sin repetir, ascendentes.
        self::assertSame([1, 3, 7, 14], Settings::parseThresholds('14, 7;3  1,7,0,x'));
    }

    public function testEmptyThresholds(): void
    {
        self::assertSame([], Settings::parseThresholds(''));
    }
}
