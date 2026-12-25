<?php

declare(strict_types=1);

namespace Tests\Advanced\VariantSkus;

use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Commands\UpdateBasicProductCommand;
use App\Domain\Catalog\Product\Enums\ProductType;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use DateTimeImmutable;

/**
 * One ShopWired product whose variations start with no SKU.
 */
final class InMemoryShopwired
{
    private const int PRODUCT_ID = 12;

    private const int FIRST_VARIATION_ID = 55;

    /** @var array<int, string|null> variation id => SKU */
    private array $variations;

    public function __construct(
        private readonly AttemptFaults $faults,
        private readonly InMemoryLinnworks $linnworks,
        int $variations,
    ) {
        $this->variations = \array_fill(self::FIRST_VARIATION_ID, $variations, null);
    }

    /**
     * @return array<int, string> variation id => SKU, for the variations that have one
     */
    public function skus(): array
    {
        return \array_filter($this->variations, static fn(?string $sku): bool => $sku !== null);
    }

    /**
     * @return list<ProductVariation>
     */
    public function variationsWithoutSku(): array
    {
        return \array_values(\array_filter(
            $this->variations(),
            static fn(ProductVariation $variation): bool => $variation->sku === null,
        ));
    }

    public function save(UpdateBasicProductCommand $command): void
    {
        $id = $command->identifier->value;

        if (! \is_int($id) || $command->type !== ProductType::Variation || ! \array_key_exists($id, $this->variations)) {
            throw new RecordNotFoundException('variation', $id);
        }

        if ($this->faults->of(VendorCall::SaveSku) === CallFault::StaffSkuSaved) {
            $this->variations[$id] = $this->linnworks->addItemByStaff();
        }

        $this->faults->whileChanging(VendorCall::SaveSku, function () use ($id, $command): void {
            if ($command->newSku !== null) {
                $this->variations[$id] = $command->newSku->value;
            }
        });
    }

    public function product(int $id): Product
    {
        return $this->faults->whileReading(VendorCall::ReadProduct, fn(): Product => $id === self::PRODUCT_ID
            ? $this->liveProduct()
            : throw new ResourceNotAvailableException('ShopWired', 'product', $id));
    }

    /**
     * @return list<ProductVariation>
     */
    private function variations(): array
    {
        return \array_map(
            static fn(int $id, ?string $sku): ProductVariation => new ProductVariation(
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
            ),
            \array_keys($this->variations),
            \array_values($this->variations),
        );
    }

    private function liveProduct(): Product
    {
        return new Product(
            id: self::PRODUCT_ID,
            sku: null,
            gtin: null,
            title: 'Fire exit sign',
            description: null,
            slug: 'fire-exit-sign',
            url: 'https://example.com/fire-exit-sign',
            price: 49.99,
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
            variations: $this->variations(),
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
