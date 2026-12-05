<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Repositories;

use App\Application\Catalog\Commands\CostPriceChangeCommand;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Catalog\Repositories\EloquentCostPriceChangeLogRepository;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversClass(EloquentCostPriceChangeLogRepository::class)]
final class EloquentCostPriceChangeLogRepositoryTest extends TestCase
{
    private const string SKU = 'COST-LOG-TEST-1';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        DB::setDefaultConnection('pgsql');
        // intentional: no DB trait — under --parallel it swaps to a per-worker database; a plain transaction keeps the fixtures private
        DB::beginTransaction();
    }

    #[Override]
    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    #[Test]
    public function a_recorded_change_is_stamped_by_the_database(): void
    {
        $this->app->make(EloquentCostPriceChangeLogRepository::class)->record([
            new CostPriceChangeCommand(
                sku: Sku::fromString(self::SKU),
                supplierId: Guid::fromTrusted('5f0c2b9e-1d3a-4c6e-9b7a-2e8f4d1c3a5b'),
                supplierName: 'Test Supplier',
                oldPrice: Money::exclusive(1.5),
                newPrice: Money::exclusive(2.25),
            ),
        ]);

        $row = DB::selectOne(
            'SELECT old_cost_price::text AS old_cost_price, new_cost_price::text AS new_cost_price, changed_at = now()::timestamptz(0) AS stamped_now FROM catalog.cost_price_changes WHERE sku = ?',
            [self::SKU],
        );

        self::assertIsObject($row);
        self::assertSame(['1.5000', '2.2500', true], [$row->old_cost_price, $row->new_cost_price, $row->stamped_now]);
    }
}
