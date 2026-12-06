<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Shopwired;

use App\Infrastructure\Shopwired\Enums\OrderSort;
use App\Infrastructure\Shopwired\OrderQueryParams;
use App\Infrastructure\Shopwired\ShopwiredQueryParams;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(OrderQueryParams::class)]
final class OrderQueryParamsTest extends TestCase
{
    #[Test]
    public function sort_survives_replacing_the_base_params(): void
    {
        $query = OrderQueryParams::forBulkFetch()
            ->withSort(OrderSort::DateDesc)
            ->withBaseParams(ShopwiredQueryParams::forBulkFetch()->withFields(['id']))
            ->toArray();

        self::assertSame('date_desc', $query['sort']);
        self::assertSame('id', $query['fields']);
    }

    #[Test]
    public function sort_survives_paging(): void
    {
        $query = OrderQueryParams::forBulkFetch()->withSort(OrderSort::DateDesc)->nextPage()->toArray();

        self::assertSame('date_desc', $query['sort']);
        self::assertSame(ShopwiredQueryParams::MAX_COUNT, $query['offset']);
    }

    #[Test]
    public function date_range_is_sent_as_unix_timestamps(): void
    {
        $from = new DateTimeImmutable('2026-01-02T03:04:05+00:00');
        $to = new DateTimeImmutable('2026-01-03T03:04:05+00:00');

        $query = new OrderQueryParams()->withFrom($from)->withTo($to)->toArray();

        self::assertSame($from->getTimestamp(), $query['from']);
        self::assertSame($to->getTimestamp(), $query['to']);
    }
}
