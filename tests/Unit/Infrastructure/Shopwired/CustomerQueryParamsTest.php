<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Shopwired;

use App\Infrastructure\Shopwired\CustomerQueryParams;
use App\Infrastructure\Shopwired\Enums\CustomerSort;
use App\Infrastructure\Shopwired\ShopwiredQueryParams;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CustomerQueryParams::class)]
final class CustomerQueryParamsTest extends TestCase
{
    #[Test]
    public function sort_survives_replacing_the_base_params(): void
    {
        $query = CustomerQueryParams::forBulkFetch()
            ->withSort(CustomerSort::CreatedDesc)
            ->withTrade(true)
            ->withBaseParams(ShopwiredQueryParams::forBulkFetch()->withEmbeds(['country']))
            ->toArray();

        self::assertSame('created_desc', $query['sort']);
        self::assertSame('1', $query['trade']);
        self::assertSame('country', $query['embed']);
    }

    #[Test]
    public function sort_survives_paging(): void
    {
        $query = CustomerQueryParams::forBulkFetch()->withSort(CustomerSort::CreatedDesc)->nextPage()->toArray();

        self::assertSame('created_desc', $query['sort']);
    }
}
