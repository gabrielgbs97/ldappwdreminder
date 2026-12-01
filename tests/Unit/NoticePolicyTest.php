<?php

declare(strict_types=1);

namespace GlpiPlugin\Ldappwdreminder\Tests;

use GlpiPlugin\Ldappwdreminder\NoticePolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(NoticePolicy::class)]
final class NoticePolicyTest extends TestCase
{
    private const DAY  = 86400;
    private const NOW  = 1735689600;              // 2025-01-01 00:00:00 UTC
    private const NOON = self::NOW + 12 * 3600;   // mediodía: "hace una hora" sigue siendo el mismo día

    private const THRESHOLDS = [1, 3, 7, 14];

    /**
     * @return array<string, array{int|null, int, int, int, list<int>, bool}>
     *         último aviso, caducidad, días restantes, ahora, umbrales, ¿avisar?
     */
    public static function cases(): array
    {
        $expires = self::NOW + 5 * self::DAY;
        $t       = self::THRESHOLDS;

        return [
            // Modo diario
            'diario: nunca avisado'                => [null, $expires, 5, self::NOON, [], true],
            'diario: ya avisado hoy'               => [self::NOON - 3600, $expires, 5, self::NOON, [], false],
            'diario: avisado ayer'                 => [self::NOON - self::DAY, $expires, 5, self::NOON, [], true],
            // Modo umbrales [1,3,7,14]
            'umbral: nunca avisado, dentro'        => [null, $expires, 5, self::NOON, $t, true],
            'umbral: nunca avisado, por encima'    => [null, self::NOW + 20 * self::DAY, 20, self::NOW, $t, false],
            'umbral: mismo tramo'                  => [$expires - 6 * self::DAY, $expires, 5, self::NOW, $t, false],
            'umbral: baja de tramo'                => [self::NOW - 4 * self::DAY, self::NOW + 2 * self::DAY, 2, self::NOW, $t, true],
            'umbral: mismo tramo bajo'             => [self::NOW - self::DAY, self::NOW + 2 * self::DAY, 2, self::NOW, $t, false],
            'umbral: aviso de ciclo anterior'      => [self::NOW - 30 * self::DAY, $expires, 5, self::NOW, $t, true],
            'umbral: nunca dos el mismo día'       => [self::NOON - 60, self::NOON + self::DAY, 1, self::NOON, $t, false],
        ];
    }

    /**
     * @param list<int> $thresholds
     */
    #[DataProvider('cases')]
    public function testShouldNotify(?int $last, int $expiresAt, int $daysLeft, int $now, array $thresholds, bool $expected): void
    {
        self::assertSame($expected, NoticePolicy::shouldNotify($last, $expiresAt, $daysLeft, $now, $thresholds));
    }

    public function testBucketPicksTheSmallestThresholdNotBelowTheDays(): void
    {
        self::assertSame(7, NoticePolicy::bucket(5, self::THRESHOLDS));
        self::assertSame(1, NoticePolicy::bucket(0, self::THRESHOLDS));
    }

    public function testBucketIsNullAboveTheLargestThreshold(): void
    {
        self::assertNull(NoticePolicy::bucket(15, self::THRESHOLDS));
    }
}
