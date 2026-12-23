<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

use App\Application\Catalog\Queries\ProductDetailQueryParams;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Application\Results\SaveManyResult;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\ValueObjects\IntId;
use LogicException;
use Override;

/**
 * alz-core's own copy of the product, which lags behind ShopWired until it is saved again.
 */
final class LocalCopy implements ProductRepositoryInterface
{
    public function __construct(
        public private(set) ProductState $product,
        private readonly SavedSettings $settings,
    ) {}

    public function letADayPass(): void
    {
        $this->product = $this->product->aDayLater();
    }

    #[Override]
    public function save(object $entity): void
    {
        $this->product = ProductShapes::state($entity);
    }

    #[Override]
    public function getProductByAnySku(Sku $sku): Product
    {
        return ProductShapes::product($this->product);
    }

    #[Override]
    public function getProduct(Sku|IntId $identifier): Product
    {
        return ProductShapes::product($this->product);
    }

    #[Override]
    public function findDetailedProductView(IntId $productId, array $includes = []): ProductView
    {
        return ProductShapes::view($this->product, $includes);
    }

    #[Override]
    public function findProductViewsOnSale(): array
    {
        return $this->product->onSaleSkus() === [] ? [] : [ProductShapes::view($this->product, [ProductInclude::Variations, ProductInclude::CustomFields])];
    }

    #[Override]
    public function hasSaleStateDrift(IntId $productId, int $saleCategoryId): bool
    {
        $isInCategory = $this->product->isInCategory($saleCategoryId);
        $hasSaleFields = $this->product->customFields !== [];

        return $this->product->onSaleSkus() !== []
            ? ! $isInCategory || ! $hasSaleFields || $this->settings->isMissing()
            : $isInCategory || $hasSaleFields || $this->settings->isLeftFromAnEarlierDay();
    }

    #[Override]
    public function getAllProductsWithSaleStateDrift(int $saleCategoryId): array
    {
        return $this->hasSaleStateDrift(IntId::from(ProductShapes::PRODUCT_ID), $saleCategoryId) ? [ProductShapes::PRODUCT_ID] : [];
    }

    #[Override]
    public function saveMany(array $entities): SaveManyResult
    {
        throw self::unused();
    }

    #[Override]
    public function findProductView(ProductDetailQueryParams $query): ProductView
    {
        throw self::unused();
    }

    #[Override]
    public function getAllExternalIds(): array
    {
        throw self::unused();
    }

    #[Override]
    public function getAllVariationExternalIds(): array
    {
        throw self::unused();
    }

    #[Override]
    public function deleteByExternalIds(array $externalIds): int
    {
        throw self::unused();
    }

    #[Override]
    public function getBasicProduct(Sku|IntId $identifier): Product|ProductVariation
    {
        throw self::unused();
    }

    #[Override]
    public function getVariation(Sku|IntId $identifier): ProductVariation
    {
        throw self::unused();
    }

    #[Override]
    public function getAllSkus(): array
    {
        throw self::unused();
    }

    #[Override]
    public function getSkusGroupedByProductId(): array
    {
        throw self::unused();
    }

    #[Override]
    public function updateStock(Sku $sku, bool $isVariation, int $newQuantity): void
    {
        throw self::unused();
    }

    #[Override]
    public function saveFromWebhook(Product $product, array $presentEmbeds = []): void
    {
        throw self::unused();
    }

    #[Override]
    public function deleteByExternalId(IntId $externalId): void
    {
        throw self::unused();
    }

    #[Override]
    public function findExternalIdsInCategory(int $categoryId): array
    {
        throw self::unused();
    }

    private static function unused(): LogicException
    {
        return new LogicException('Not part of a sale');
    }
}
