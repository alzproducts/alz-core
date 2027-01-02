<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Jobs\Linnworks;

use App\Application\Contracts\Catalog\CostPriceChangeLogRepositoryInterface;
use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\Linnworks\LinnworksSyncDispatcherInterface;
use App\Application\Contracts\Linnworks\StockItemSupplierRepositoryInterface;
use App\Application\Linnworks\Resolvers\SupplierGuidResolver;
use App\Application\Linnworks\UpdateCostPriceBySupplier\UpdateCostPriceBySupplierUseCase;
use App\Domain\Catalog\Product\Commands\UpdateCostPriceCommand;
use App\Domain\Catalog\Product\ValueObjects\EarlierPrices;
use App\Domain\Catalog\Product\ValueObjects\ProductSupplier;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Inventory\ValueObjects\StockItemSupplierStat;
use App\Domain\Inventory\ValueObjects\Supplier;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Jobs\Linnworks\UpdateCostPriceBatchJob;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class LateCostRetryTest extends TestCase
{
    private const string ITEM = '11111111-1111-4111-8111-111111111111';
    private const string SUPPLIER = '22222222-2222-4222-8222-222222222222';

    private StockItemSupplierStat $linnworks;
    private bool $down = true;

    /** The local copy of the cost, which each save through alz-core updates. */
    private ?Money $local = null;

    #[Test]
    public function a_late_bulk_retry_keeps_the_newer_cost_price(): void
    {
        $useCase = $this->useCase(new NullLogger());
        $job = self::bulkChange(5.0);
        $asksForRetry = false;
        try {
            $job->handle($useCase);
        } catch (ExternalServiceUnavailableException) {
            $asksForRetry = true;
        }
        self::assertTrue($asksForRetry);
        self::assertSame(4.0, $this->linnworks->purchasePrice->toNet());

        $this->down = false;
        $useCase->execute('Acme', [self::cost(6.0)]);
        self::assertSame(6.0, $this->linnworks->purchasePrice->toNet(), 'staff save landed');

        $job->handle($useCase);
        self::assertSame(6.0, $this->linnworks->purchasePrice->toNet(), 'the newer cost survives the retry');
    }

    #[Test]
    public function a_sku_skipped_for_a_newer_cost_is_named_in_a_warning(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(
            'Bulk cost price update: SKU skipped, a newer cost was saved after this change was queued',
            ['supplier_name' => 'Acme', 'sku' => 'SKU-1'],
        );
        $this->down = false;
        $useCase = $this->useCase($logger);
        $useCase->execute('Acme', [self::cost(6.0)]);

        self::bulkChange(5.0)->handle($useCase);
    }

    #[Test]
    public function a_bulk_change_with_no_newer_cost_is_saved_without_a_warning(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');
        $this->down = false;
        $useCase = $this->useCase($logger);

        $job = self::bulkChange(5.0);
        $job->handle($useCase);
        $job->handle($useCase);

        self::assertSame(5.0, $this->linnworks->purchasePrice->toNet());
    }

    private function useCase(LoggerInterface $logger): UpdateCostPriceBySupplierUseCase
    {
        $item = new Guid(self::ITEM);
        $this->local = Money::exclusive(4.0);
        $this->linnworks = new StockItemSupplierStat($item, null, new Guid(self::SUPPLIER), 'Acme', null, null, Money::exclusive(4.0), true, null, null, null, null, null, null, null, null);
        $read = self::createStub(InventoryClientInterface::class);
        $read->method('resolveStockItemIds')->willReturn(['SKU-1' => $item]);
        $read->method('getSuppliers')->willReturn([new Supplier(self::SUPPLIER, 'Acme', ...\array_fill(0, 13, null))]);
        $read->method('getStockSupplierStatsBulk')->willReturnCallback(fn(): array => [self::ITEM => [$this->linnworks]]);
        $write = self::createStub(InventoryUpdateClientInterface::class);
        $write->method('updateStockSupplierStats')->willReturnCallback(function (array $stats): void {
            if ($this->down) {
                throw new ExternalServiceUnavailableException('Linnworks');
            }
            $this->linnworks = $stats[0];
        });
        $local = self::createStub(StockItemSupplierRepositoryInterface::class);
        $local->method('getSuppliersBySkus')->willReturnCallback(fn(): array => ['SKU-1' => [new ProductSupplier('Acme', $this->local, true)]]);
        $local->method('bulkUpdatePurchasePrices')->willReturnCallback(function (string $supplier, array $pricesBySku): void {
            $this->local = Money::exclusive($pricesBySku['SKU-1']);
        });

        return new UpdateCostPriceBySupplierUseCase($read, $write, $local, new SupplierGuidResolver($read), self::createStub(LinnworksSyncDispatcherInterface::class), $logger, self::createStub(CostPriceChangeLogRepositoryInterface::class));
    }

    private static function bulkChange(float $net): UpdateCostPriceBatchJob
    {
        return new UpdateCostPriceBatchJob('Acme', [self::cost($net)], new EarlierPrices(['SKU-1' => Money::exclusive(4.0)]));
    }

    private static function cost(float $net): UpdateCostPriceCommand
    {
        return new UpdateCostPriceCommand(Sku::fromString('SKU-1'), Money::exclusive($net));
    }
}
