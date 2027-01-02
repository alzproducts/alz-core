<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Product\Transformers;

use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Transformers\ProductRetailPricingTransformer;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductRetailPricing;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProductRetailPricingTransformer::class)]
final class ProductRetailPricingTransformerTest extends TestCase
{
    #[Test]
    public function master_product_only_with_no_sale(): void
    {
        $product = self::createProduct('MASTER-001', 29.99, null);

        $map = ProductRetailPricingTransformer::fromProduct($product);

        self::assertCount(1, $map);
        self::assertArrayHasKey('MASTER-001', $map);
        self::assertSame(29.99, $map['MASTER-001']->basePrice->toGross());
        self::assertNull($map['MASTER-001']->salePrice);
    }

    #[Test]
    public function master_product_with_sale(): void
    {
        $product = self::createProduct('MASTER-001', 29.99, 19.99);

        $map = ProductRetailPricingTransformer::fromProduct($product);

        self::assertSame(29.99, $map['MASTER-001']->basePrice->toGross());
        self::assertSame(19.99, $map['MASTER-001']->salePrice->toGross());
    }

    #[Test]
    public function master_with_variations(): void
    {
        $product = self::createProduct('MASTER-001', 20.00, null, [
            self::createVariation(1, 'VAR-001', 25.00, null),
            self::createVariation(2, 'VAR-002', null, 15.00),
        ]);

        $map = ProductRetailPricingTransformer::fromProduct($product);

        self::assertCount(3, $map);

        self::assertSame(20.0, $map['MASTER-001']->basePrice->toGross());

        self::assertSame(25.0, $map['VAR-001']->basePrice->toGross());
        self::assertNull($map['VAR-001']->salePrice);

        self::assertSame(20.0, $map['VAR-002']->basePrice->toGross());
        self::assertSame(15.0, $map['VAR-002']->salePrice->toGross());
    }

    #[Test]
    public function skips_variations_with_null_sku(): void
    {
        $product = self::createProduct('MASTER-001', 20.00, null, [
            self::createVariation(1, 'VAR-001', 25.00, null),
            self::createVariation(2, null, 15.00, null),
        ]);

        $map = ProductRetailPricingTransformer::fromProduct($product);

        self::assertCount(2, $map);
        self::assertArrayHasKey('MASTER-001', $map);
        self::assertArrayHasKey('VAR-001', $map);
    }

    #[Test]
    public function skips_variations_with_empty_sku(): void
    {
        $product = self::createProduct('MASTER-001', 20.00, null, [
            self::createVariation(1, '', 25.00, null),
        ]);

        $map = ProductRetailPricingTransformer::fromProduct($product);

        self::assertCount(1, $map);
        self::assertArrayHasKey('MASTER-001', $map);
    }

    #[Test]
    public function master_product_compare_price_mapped_to_rrp(): void
    {
        $product = self::createProduct('MASTER-001', 29.99, null, comparePrice: 39.99);

        $map = ProductRetailPricingTransformer::fromProduct($product);

        self::assertSame(39.99, $map['MASTER-001']->rrp->toGross());
    }

    #[Test]
    public function variation_rrp_is_always_null_regardless_of_master(): void
    {
        $product = self::createProduct('MASTER-001', 29.99, null, comparePrice: 39.99, variations: [
            self::createVariation(1, 'VAR-001', 25.00, null),
        ]);

        $map = ProductRetailPricingTransformer::fromProduct($product);

        self::assertNull($map['VAR-001']->rrp);
    }

    #[Test]
    public function variation_without_prices_inherits_parent_sale_price(): void
    {
        $product = self::createProduct('MASTER-001', 10.00, 8.00, [
            self::createVariation(1, 'VAR-001', null, null),
        ]);

        $map = ProductRetailPricingTransformer::fromProduct($product);

        self::assertSame(10.0, $map['VAR-001']->basePrice->toGross());
        self::assertSame(8.0, $map['VAR-001']->effectivePrice()->toGross());
    }

    #[Test]
    public function variation_own_sale_price_wins_over_parent_sale_price(): void
    {
        $product = self::createProduct('MASTER-001', 10.00, 8.00, [
            self::createVariation(1, 'VAR-001', null, 6.00),
        ]);

        $map = ProductRetailPricingTransformer::fromProduct($product);

        self::assertSame(6.0, $map['VAR-001']->effectivePrice()->toGross());
    }

    #[Test]
    public function variation_zero_sale_price_is_not_replaced_by_parent_sale_price(): void
    {
        $product = self::createProduct('MASTER-001', 10.00, 8.00, [
            self::createVariation(1, 'VAR-001', null, 0.00),
        ]);

        $map = ProductRetailPricingTransformer::fromProduct($product);

        self::assertFalse($map['VAR-001']->saleActive());
        self::assertSame(10.0, $map['VAR-001']->effectivePrice()->toGross());
    }

    #[Test]
    #[TestWith([5.00])]
    #[TestWith([8.00])]
    public function variation_priced_at_or_below_parent_sale_price_keeps_its_own_price(float $variationPrice): void
    {
        $product = self::createProduct('MASTER-001', 10.00, 8.00, [
            self::createVariation(1, 'VAR-001', $variationPrice, null),
        ]);

        $map = ProductRetailPricingTransformer::fromProduct($product);

        self::assertFalse($map['VAR-001']->saleActive());
        self::assertSame($variationPrice, $map['VAR-001']->effectivePrice()->toGross());
    }

    #[Test]
    public function leaves_out_a_master_product_with_a_blank_sku(): void
    {
        $product = self::createProduct('', 20.00, null, [
            self::createVariation(1, 'VAR-001', 25.00, null),
        ]);

        self::assertSame(['VAR-001'], \array_keys(ProductRetailPricingTransformer::fromProduct($product)));
    }

    #[Test]
    #[TestWith([null])]
    #[TestWith([''])]
    public function a_variation_without_a_sku_does_not_stop_later_variations(?string $missingSku): void
    {
        $product = self::createProduct('MASTER-001', 20.00, null, [
            self::createVariation(1, $missingSku, 15.00, null),
            self::createVariation(2, 'VAR-002', 25.00, null),
        ]);

        self::assertSame(['MASTER-001', 'VAR-002'], \array_keys(ProductRetailPricingTransformer::fromProduct($product)));
    }

    #[Test]
    public function variations_are_repriced_under_a_new_parent_sale(): void
    {
        $product = self::createProduct('MASTER-001', 20.00, null, [
            self::createVariation(1, 'VAR-001', null, null),
            self::createVariation(2, 'VAR-002', 25.00, null),
        ]);

        $map = ProductRetailPricingTransformer::variationsUnderParentPricing(
            $product,
            ProductRetailPricing::forMainProduct(30.00, 24.00),
        );

        self::assertSame(['VAR-001', 'VAR-002'], \array_keys($map));
        self::assertSame(30.0, $map['VAR-001']->basePrice->toGross());
        self::assertSame(24.0, $map['VAR-001']->salePrice?->toGross());
        self::assertSame(25.0, $map['VAR-002']->basePrice->toGross());
        self::assertSame(24.0, $map['VAR-002']->salePrice?->toGross());
    }

    #[Test]
    public function variations_lose_an_inherited_sale_when_the_new_parent_has_none(): void
    {
        $product = self::createProduct('MASTER-001', 20.00, 15.00, [
            self::createVariation(1, 'VAR-001', null, null),
        ]);

        $map = ProductRetailPricingTransformer::variationsUnderParentPricing(
            $product,
            ProductRetailPricing::forMainProduct(30.00, null),
        );

        self::assertSame(30.0, $map['VAR-001']->basePrice->toGross());
        self::assertNull($map['VAR-001']->salePrice);
    }

    /**
     * @param list<ProductVariation> $variations
     */
    private static function createProduct(
        string $masterSku,
        float $price,
        ?float $salePrice,
        array $variations = [],
        ?float $comparePrice = null,
    ): Product {
        return new Product(
            id: 1,
            sku: $masterSku,
            gtin: null,
            title: 'Test Product',
            description: null,
            slug: 'test-product',
            url: 'https://example.com/test',
            price: $price,
            costPrice: null,
            salePrice: $salePrice,
            comparePrice: $comparePrice,
            stock: 100,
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
            createdAt: new DateTimeImmutable('2024-01-01'),
            updatedAt: new DateTimeImmutable('2024-01-01'),
        );
    }

    private static function createVariation(
        int $id,
        ?string $sku,
        ?float $price,
        ?float $salePrice,
    ): ProductVariation {
        return new ProductVariation(
            id: $id,
            productExternalId: 1,
            sku: $sku,
            priceOverride: $price,
            costPrice: null,
            salePrice: $salePrice,
            stock: 50,
            weight: null,
            gtin: null,
            mpn: null,
            imageIndex: null,
        );
    }
}
