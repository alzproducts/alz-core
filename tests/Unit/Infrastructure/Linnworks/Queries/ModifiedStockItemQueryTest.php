<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Linnworks\Queries;

use App\Infrastructure\Linnworks\Queries\ModifiedStockItemQuery;
use App\Infrastructure\Linnworks\Responses\SqlQueryResponse;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(ModifiedStockItemQuery::class)]
final class ModifiedStockItemQueryTest extends TestCase
{
    #[Test]
    public function it_limits_rows_to_the_declared_limit(): void
    {
        $sql = new ModifiedStockItemQuery(new DateTimeImmutable('2026-03-15 10:00:00'))->buildSql();

        $this->assertStringContainsString('SELECT TOP ' . ModifiedStockItemQuery::LIMIT . ' ', $sql);
    }

    #[Test]
    public function it_marks_a_full_page_as_truncated(): void
    {
        $page = new ModifiedStockItemQuery(new DateTimeImmutable())->mapResponse(self::responseWithRows(ModifiedStockItemQuery::LIMIT));

        $this->assertTrue($page->truncated);
        $this->assertCount(ModifiedStockItemQuery::LIMIT, $page->items);
    }

    #[Test]
    public function it_leaves_a_short_page_untruncated(): void
    {
        $page = new ModifiedStockItemQuery(new DateTimeImmutable())->mapResponse(self::responseWithRows(2));

        $this->assertFalse($page->truncated);
        $this->assertSame('2026-03-15 10:00:01', $page->latestModifiedDate()?->format('Y-m-d H:i:s'));
    }

    private static function responseWithRows(int $count): SqlQueryResponse
    {
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $rows[] = [
                'pkStockItemID' => \sprintf('00000000-0000-0000-0000-%012d', $i),
                'ModifiedDate' => \sprintf('2026-03-15 10:%02d:%02d', \intdiv($i, 60) % 60, $i % 60),
            ];
        }

        return new SqlQueryResponse(isError: false, totalResults: $count, columns: [], results: $rows);
    }
}
