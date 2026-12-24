<?php

declare(strict_types=1);

namespace Tests\Advanced\Linnworks;

use App\Application\Catalog\Results\CostPriceUpdateResult;
use App\Application\Catalog\Results\FailedCostPriceUpdateResult;
use App\Application\Contracts\Catalog\CostPriceChangeLogRepositoryInterface;
use App\Application\Contracts\Linnworks\LinnworksSyncDispatcherInterface;
use App\Application\Contracts\Linnworks\StockItemSupplierRepositoryInterface;
use App\Application\Linnworks\Resolvers\SupplierGuidResolver;
use App\Application\Linnworks\UpdateCostPriceBySupplier\UpdateCostPriceBySupplierUseCase;
use App\Domain\Catalog\Product\Commands\UpdateCostPriceCommand;
use App\Domain\Catalog\Product\ValueObjects\ProductSupplier;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Infrastructure\Linnworks\Clients\InventoryClient;
use App\Infrastructure\Linnworks\Clients\InventoryUpdateClient;
use App\Infrastructure\Linnworks\Contracts\LinnworksTransportInterface;
use Eris\Generators;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Log;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Tests\Advanced\Runner\AbstractPropertyTestCase;

/**
 * Known gaps, left out: a minimum, maximum or average price with more than 2 decimals is rounded (COR-553), and no document
 * says what a whole-number stock item id of 0 means, or which price wins when a batch names one SKU twice.
 *
 * @phpstan-import-type StockItem from StockItemList
 */
#[CoversNothing]
final class CostPriceUpdateProperties extends AbstractPropertyTestCase
{
    private const string SUPPLIER = 'Acme';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // intentional: Linnworks answers are read with Laravel Data, which looks its settings up in an application.
        $application = new Application(\dirname(__DIR__, 3));
        $application->instance('config', new Repository(['data' => ['structure_caching' => ['enabled' => false]]]));
        $application->register(LaravelDataServiceProvider::class);
        Facade::setFacadeApplication($application);
        Log::swap(new NullLogger());
    }

    #[Override]
    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance(null);
        parent::tearDown();
    }

    #[Test]
    public function a_cost_price_update_changes_only_the_purchase_price(): void
    {
        $this->property(
            /** @param list<StockItem> $items */
            static function (array $items, bool $looksUpIdsInCapitals, bool $listsIdsInCapitals): void {
                $linnworks = new InMemoryLinnworks($items, $looksUpIdsInCapitals, $listsIdsInCapitals);
                $expected = $linnworks->rows();
                foreach ($items as $item) {
                    $key = self::namedRowKey($item);
                    if ($item['newPence'] !== null && isset($expected[$key])) {
                        $expected[$key]['PurchasePrice'] = (float) ($item['newPence'] / 100);
                    }
                }

                self::update($linnworks, $items);

                self::assertSame($expected, $linnworks->rows());
            },
            new StockItemList(),
            Generators::bool(),
            Generators::bool(),
        );
    }

    #[Test]
    public function each_requested_sku_gets_its_price_or_a_failure(): void
    {
        $this->property(
            /** @param list<StockItem> $items */
            static function (array $items, bool $looksUpIdsInCapitals, bool $listsIdsInCapitals): void {
                $linnworks = new InMemoryLinnworks($items, $looksUpIdsInCapitals, $listsIdsInCapitals);

                $result = self::update($linnworks, $items);

                $withoutPrice = [];
                foreach ($items as $item) {
                    $price = $linnworks->rows()[self::namedRowKey($item)]['PurchasePrice'] ?? null;
                    if ($item['newPence'] !== null && $price !== (float) ($item['newPence'] / 100)) {
                        $withoutPrice[] = $item['sku'];
                    }
                }
                $failed = \array_map(static fn(FailedCostPriceUpdateResult $failure): string => $failure->sku->value, $result->failures);
                \sort($withoutPrice, SORT_STRING);
                \sort($failed, SORT_STRING);

                self::assertSame($withoutPrice, $failed);
            },
            new StockItemList(),
            Generators::bool(),
            Generators::bool(),
        );
    }

    /**
     * @param StockItem $item
     */
    private static function namedRowKey(array $item): string
    {
        return InMemoryLinnworks::rowKey($item['id'], StockItemList::SUPPLIER_IDS[self::SUPPLIER]);
    }

    /**
     * @param list<StockItem> $items
     */
    private static function update(InMemoryLinnworks $linnworks, array $items): CostPriceUpdateResult
    {
        $commands = [];
        $localSuppliers = [];
        foreach ($items as $item) {
            if ($item['newPence'] !== null) {
                $commands[] = new UpdateCostPriceCommand(Sku::fromString($item['sku']), Money::exclusive($item['newPence'] / 100));
                $localSuppliers[$item['sku']] = [new ProductSupplier(self::SUPPLIER, null, isDefault: true)];
            }
        }

        // intentional: new stubs for each case, since a stub keeps every call it has had.
        $transport = self::createStub(LinnworksTransportInterface::class);
        foreach (['post', 'postJson', 'postFormParams'] as $method) {
            $transport->method($method)->willReturnCallback($linnworks->answer(...));
        }
        $client = new InventoryClient($transport);

        return new UpdateCostPriceBySupplierUseCase(
            $client,
            new InventoryUpdateClient($transport, $client),
            self::createConfiguredStub(StockItemSupplierRepositoryInterface::class, ['getSuppliersBySkus' => $localSuppliers]),
            new SupplierGuidResolver($client),
            self::createStub(LinnworksSyncDispatcherInterface::class),
            new NullLogger(),
            self::createStub(CostPriceChangeLogRepositoryInterface::class),
        )->execute(self::SUPPLIER, $commands);
    }
}
