<?php

declare(strict_types=1);

namespace Tests\Unit\DevTools\Catalog\ProductList;

use App\DevTools\Catalog\ProductList\BenchStatistics;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(BenchStatistics::class)]
final class BenchStatisticsTest extends TestCase
{
    #[Test]
    public function the_percentile_is_a_measured_value_by_nearest_rank_never_an_interpolation(): void
    {
        $values = [40.0, 10.0, 30.0, 20.0];

        self::assertSame(20.0, BenchStatistics::nearestRankMedian($values));
        self::assertSame(40.0, BenchStatistics::nearestRankPercentile($values, 95.0));
        self::assertSame(10.0, BenchStatistics::nearestRankPercentile($values, 0.0));
    }
}
