<?php

declare(strict_types=1);

namespace Tests\Advanced\VariantSkus;

use App\Application\Inventory\Params\CreateStockItemParams;
use App\Application\Inventory\Services\GenerateStockItemFromVariationService;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Guid;
use App\Domain\ValueObjects\TaxRate;

/**
 * Repeated runs over one product. As GenerateVariantSkusUseCase does, each run tries every variation that has no SKU in
 * ShopWired and goes on after one fails.
 *
 * @phpstan-import-type Attempt from AttemptList
 */
final class VariantSkuHistory
{
    private const string A_GUID = '550e8400-e29b-41d4-a716-446655440001';

    public readonly InMemoryLinnworks $linnworks;

    public readonly InMemoryShopwired $shopwired;

    public readonly CriticalLog $criticalLog;

    /** @var array<int, string> variation id => the SKU the service returned for it */
    public private(set) array $returnedSkus = [];

    /** @var list<int> the variations that got no SKU from an attempt in which every call was answered */
    public private(set) array $failedWithoutFault = [];

    /** @var array<string, string> stock item id => SKU, for the unused items an attempt left though it could have cleaned up */
    public private(set) array $itemsLeftWithoutCause = [];

    private readonly AttemptFaults $faults;

    /**
     * @param bool $hasDetails whether each item also gets a supplier, an extended property and an image
     */
    public function __construct(int $variations, private readonly bool $hasDetails)
    {
        $this->faults = new AttemptFaults();
        $this->linnworks = new InMemoryLinnworks($this->faults);
        $this->shopwired = new InMemoryShopwired($this->faults, $this->linnworks, $variations);
        $this->criticalLog = new CriticalLog();
    }

    /**
     * @param list<Attempt> $attempts the last run finishes with healthy attempts when these run out
     */
    public function play(GenerateStockItemFromVariationService $service, array $attempts): void
    {
        while ($attempts !== [] && $this->shopwired->variationsWithoutSku() !== []) {
            foreach ($this->shopwired->variationsWithoutSku() as $variation) {
                $this->faults->startAttempt(\array_shift($attempts) ?? []);
                $unusedBefore = $this->unusedItems();
                $this->attempt($service, $variation);

                if (! \array_any($this->faults->failedCalls, static fn(VendorCall $call): bool => $call->isNeededToCleanUp())) {
                    $this->itemsLeftWithoutCause += \array_diff_key($this->unusedItems(), $unusedBefore);
                }
            }
        }
    }

    /**
     * @return array<string, string> stock item id => SKU, for the Linnworks items whose SKU no variation has
     */
    public function unusedItems(): array
    {
        return \array_diff($this->linnworks->skus, $this->shopwired->skus());
    }

    private function attempt(GenerateStockItemFromVariationService $service, ProductVariation $variation): void
    {
        try {
            $this->returnedSkus[$variation->id] = $service->generate($this->params(), $variation)->value;
        } catch (AbstractApiException) {
            if ($this->faults->failedCalls === []) {
                $this->failedWithoutFault[] = $variation->id;
            }
        }
    }

    private function params(): CreateStockItemParams
    {
        return new CreateStockItemParams(
            categoryId: new Guid(self::A_GUID),
            title: 'Fire exit sign - Large',
            retailPrice: Money::inclusive(49.99),
            taxRate: TaxRate::standard(),
            supplierId: $this->hasDetails ? new Guid(self::A_GUID) : null,
            extendedProperties: $this->hasDetails ? ['Material' => 'Rigid plastic'] : [],
            imageUrl: $this->hasDetails ? 'https://example.com/fire-exit-sign.jpg' : null,
        );
    }
}
