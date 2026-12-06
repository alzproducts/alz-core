<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Linnworks\Support;

use App\Infrastructure\Linnworks\Support\LinnworksMinimumLevel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(LinnworksMinimumLevel::class)]
final class LinnworksMinimumLevelTest extends TestCase
{
    #[Test]
    #[DataProvider('storedLevels')]
    public function a_negative_stored_level_means_not_set(?int $stored, ?int $expected): void
    {
        self::assertSame($expected, LinnworksMinimumLevel::decode($stored));
    }

    /**
     * @return iterable<string, array{?int, ?int}>
     */
    public static function storedLevels(): iterable
    {
        yield 'missing' => [null, null];
        yield 'Linnworks not-set sentinel' => [-1, null];
        yield 'any other negative' => [-5, null];
        yield 'zero is a real level' => [0, 0];
        yield 'positive level' => [12, 12];
    }
}
