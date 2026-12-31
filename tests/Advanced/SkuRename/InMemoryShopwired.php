<?php

declare(strict_types=1);

namespace Tests\Advanced\SkuRename;

use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Commands\UpdateBasicProductCommand;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;

/**
 * One product, renamed itself or through the second of its two variations, and the local copy of it that a rename leaves alone.
 * The other SKU is on the product and its first variation when the second is renamed, so reading the wrong one shows.
 */
final class InMemoryShopwired
{
    private const int PRODUCT_ID = 500;

    private const int OTHER_VARIATION_ID = 501;

    private const int RENAMED_VARIATION_ID = 502;

    private readonly Product|ProductVariation $localCopy;

    private int $renameCalls = 0;

    public function __construct(
        private readonly FaultScript $faults,
        private string $sku,
        private readonly string $otherSku,
        private readonly bool $renamesVariation,
    ) {
        $this->localCopy = $renamesVariation ? self::variation(self::RENAMED_VARIATION_ID, $sku) : $this->liveProduct();
    }

    public function sku(): string
    {
        return $this->sku;
    }

    public function renameCalls(): int
    {
        return $this->renameCalls;
    }

    public function localCopy(Sku|IntId $identifier): Product|ProductVariation
    {
        return $this->faults->during(CalledSystem::LocalProducts, 'look-up', fn(): Product|ProductVariation => $identifier->value === $this->localCopy->sku
            ? $this->localCopy
            : throw CalledSystem::LocalProducts->notFound());
    }

    public function rename(UpdateBasicProductCommand $command): void
    {
        ++$this->renameCalls;
        $this->localCopy($command->identifier);
        $this->faults->during(CalledSystem::ShopwiredUpdates, 'rename', function () use ($command): void {
            $this->sku = $command->newSku->value ?? $this->sku;
        });
    }

    public function product(int $id): Product
    {
        return $this->faults->during(CalledSystem::ShopwiredProducts, 'read', fn(): Product => $id === self::PRODUCT_ID
            ? $this->liveProduct()
            : throw new ResourceNotAvailableException(CalledSystem::ShopwiredProducts->value, 'product', $id));
    }

    private function liveProduct(): Product
    {
        return $this->renamesVariation
            ? self::productHolding($this->otherSku, [
                self::variation(self::OTHER_VARIATION_ID, $this->otherSku),
                self::variation(self::RENAMED_VARIATION_ID, $this->sku),
            ])
            : self::productHolding($this->sku, []);
    }

    private static function variation(int $id, string $sku): ProductVariation
    {
        return new ProductVariation(
            id: $id,
            productExternalId: self::PRODUCT_ID,
            sku: $sku,
            priceOverride: null,
            costPrice: null,
            salePrice: null,
            stock: 0,
            weight: null,
            gtin: null,
            mpn: null,
            imageIndex: null,
        );
    }

    /**
     * @param list<ProductVariation> $variations
     */
    private static function productHolding(string $sku, array $variations): Product
    {
        return new Product(
            id: self::PRODUCT_ID,
            sku: $sku,
            gtin: null,
            title: 'Test Product',
            description: null,
            slug: 'test-product',
            url: 'https://example.com/test-product',
            price: 29.99,
            costPrice: null,
            salePrice: null,
            comparePrice: null,
            stock: 0,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: [],
            variations: $variations,
            images: [],
            rawCustomFields: [],
            customFields: CustomFieldValueList::empty(),
            rawFilters: [],
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable('2026-01-01'),
            updatedAt: new DateTimeImmutable('2026-01-01'),
        );
    }
}
