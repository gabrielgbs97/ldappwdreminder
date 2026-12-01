<?php

declare(strict_types=1);

namespace GlpiPlugin\Ldappwdreminder\Tests;

use GlpiPlugin\Ldappwdreminder\ExpirationCalculator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExpirationCalculator::class)]
final class ExpirationCalculatorTest extends TestCase
{
    private const NOW = 1735689600; // 2025-01-01 00:00:00 UTC

    /**
     * @return array<string, array{string|int|null, int|null}>
     */
    public static function filetimes(): array
    {
        return [
            '2025-01-01 UTC'                => ['133801632000000000', 1735689600],
            '0 = debe cambiarla ya'         => ['0', null],
            '0x7FFF... = no caduca'         => ['9223372036854775807', null],
            'cadena vacía'                  => ['', null],
            'null'                          => [null, null],
            'no numérico'                   => ['abc', null],
            'con ceros a la izquierda'      => ['0133801632000000000', 1735689600],
            'entero nativo'                 => [133801632000000000, 1735689600],
        ];
    }

    #[DataProvider('filetimes')]
    public function testFiletimeToUnix(string|int|null $raw, ?int $expected): void
    {
        self::assertSame($expected, ExpirationCalculator::filetimeToUnix($raw));
    }

    public function testDaysLeftTruncatesLikeTimeSpanDays(): void
    {
        self::assertSame(3, ExpirationCalculator::daysLeft(self::NOW + 3 * 86400 + 23 * 3600, self::NOW));
        self::assertSame(0, ExpirationCalculator::daysLeft(self::NOW, self::NOW));
    }

    public function testDaysLeftIsNullWhenAlreadyExpired(): void
    {
        self::assertNull(ExpirationCalculator::daysLeft(self::NOW - 1, self::NOW));
    }

    /**
     * @return array<string, array{int|null, int, bool}>
     */
    public static function windows(): array
    {
        return [
            '0 dentro'    => [0, 7, true],
            '6 dentro'    => [6, 7, true],
            '7 fuera'     => [7, 7, false],
            'null fuera'  => [null, 7, false],
        ];
    }

    #[DataProvider('windows')]
    public function testIsInWindow(?int $days, int $window, bool $expected): void
    {
        self::assertSame($expected, ExpirationCalculator::isInWindow($days, $window));
    }
}
