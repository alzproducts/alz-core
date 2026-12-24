<?php

declare(strict_types=1);

namespace Tests\Advanced\VariantSkus;

use App\Application\Contracts\Linnworks\InventoryClientInterface;
use App\Application\Contracts\Linnworks\InventoryUpdateClientInterface;
use App\Application\Contracts\LockManagerInterface;
use App\Application\Contracts\Shopwired\BasicProductUpdateClientInterface;
use App\Application\Contracts\Shopwired\ProductClientInterface;
use App\Application\Inventory\Services\GenerateStockItemFromVariationService;
use App\Application\Inventory\Services\LinnworksStockItemCreatorService;
use App\Domain\ValueObjects\Guid;
use Closure;
use Eris\Generators;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Advanced\Runner\AbstractPropertyTestCase;
use Tests\Advanced\Runner\WholeNumber;

/**
 * The rule is COR-531's: a new SKU ends in both ShopWired and Linnworks or in neither, or is logged at critical level when that
 * cannot be confirmed. Left out, as its pull request lists them as accepted or skipped: a ShopWired save that lands after its
 * read-back, a request stopped part-way, and a retry that ShopWired refuses after it saved the first try.
 *
 * @phpstan-import-type Attempt from AttemptList
 */
#[CoversNothing]
final class VariantSkuProperties extends AbstractPropertyTestCase
{
    private const int MOST_VARIATIONS = 3;

    #[Test]
    public function a_sku_in_shopwired_always_has_its_linnworks_item(): void
    {
        $this->checkHistories(static function (VariantSkuHistory $history): void {
            foreach ($history->shopwired->skus() as $variationId => $sku) {
                self::assertContains($sku, $history->linnworks->skus, "Linnworks has no item for the SKU of variation {$variationId}");
            }
        });
    }

    #[Test]
    public function a_linnworks_item_no_variation_uses_is_logged_as_critical(): void
    {
        $this->checkHistories(static function (VariantSkuHistory $history): void {
            foreach ($history->unusedItems() as $stockItemId => $sku) {
                self::assertTrue($history->criticalLog->names($stockItemId), "No variation uses {$sku}, and no critical entry names its item {$stockItemId}");
            }
        });
    }

    #[Test]
    public function an_item_no_variation_uses_is_left_only_when_a_read_back_or_delete_fails(): void
    {
        $this->checkHistories(static function (VariantSkuHistory $history): void {
            self::assertSame([], $history->itemsLeftWithoutCause);
        });
    }

    #[Test]
    public function a_generated_sku_is_in_both_systems(): void
    {
        $this->checkHistories(static function (VariantSkuHistory $history): void {
            foreach ($history->returnedSkus as $variationId => $sku) {
                self::assertSame($sku, $history->shopwired->skus()[$variationId] ?? null, "ShopWired has another SKU for variation {$variationId}");
                self::assertContains($sku, $history->linnworks->skus, "Linnworks has no item for the SKU of variation {$variationId}");
            }
        });
    }

    #[Test]
    public function no_two_variations_share_a_generated_sku(): void
    {
        $this->checkHistories(static function (VariantSkuHistory $history): void {
            $skus = $history->shopwired->skus();

            self::assertSame(\array_unique($skus), $skus);
        });
    }

    #[Test]
    public function an_attempt_whose_calls_are_all_answered_generates_a_sku(): void
    {
        $this->checkHistories(static function (VariantSkuHistory $history): void {
            self::assertSame([], $history->failedWithoutFault);
        });
    }

    /**
     * @param Closure(VariantSkuHistory): void $rule
     */
    private function checkHistories(Closure $rule): void
    {
        $this->property(
            /** @param list<Attempt> $attempts */
            static function (int $variations, bool $hasDetails, array $attempts) use ($rule): void {
                $history = new VariantSkuHistory($variations, $hasDetails);
                $history->play(self::service($history), $attempts);

                $rule($history);
            },
            WholeNumber::between(1, self::MOST_VARIATIONS),
            Generators::bool(),
            new AttemptList(),
        );
    }

    private static function service(VariantSkuHistory $history): GenerateStockItemFromVariationService
    {
        // intentional: new stubs for each history, since a stub keeps every call it has had.
        $inventory = self::createStub(InventoryClientInterface::class);
        $inventory->method('getNewItemNumber')->willReturnCallback($history->linnworks->newItemNumber(...));
        $inventory->method('getStockItemFull')->willReturnCallback($history->linnworks->item(...));
        $inventoryUpdates = self::createStub(InventoryUpdateClientInterface::class);
        $inventoryUpdates->method('newStockItemId')->willReturnCallback($history->linnworks->newStockItemId(...));
        $inventoryUpdates->method('addInventoryItem')->willReturnCallback($history->linnworks->add(...));
        $inventoryUpdates->method('deleteInventoryItem')->willReturnCallback($history->linnworks->delete(...));
        foreach (['createSupplierStat' => VendorCall::LinkSupplier, 'addExtendedProperty' => VendorCall::AddProperty, 'addImage' => VendorCall::AddImage] as $method => $call) {
            $inventoryUpdates->method($method)->willReturnCallback(static function (Guid $identifier) use ($history, $call): void {
                $history->linnworks->setUp($call, $identifier);
            });
        }
        $shopwired = self::createStub(BasicProductUpdateClientInterface::class);
        $shopwired->method('update')->willReturnCallback($history->shopwired->save(...));
        $shopwiredProducts = self::createStub(ProductClientInterface::class);
        $shopwiredProducts->method('getProductById')->willReturnCallback($history->shopwired->product(...));
        $locks = self::createStub(LockManagerInterface::class);
        $locks->method('withLock')->willReturnCallback(
            static fn(string $name, int $timeoutSeconds, int $holdSeconds, Closure $callback): mixed => $callback(),
        );

        return new GenerateStockItemFromVariationService(
            new LinnworksStockItemCreatorService($inventory, $inventoryUpdates, $locks, $history->criticalLog),
            $inventoryUpdates,
            $shopwired,
            $shopwiredProducts,
            $history->criticalLog,
        );
    }
}
