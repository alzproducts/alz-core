<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Product\Resolvers;

use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Resolvers\InheritedPriceChangeResolver;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductRetailPricing;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Catalog\Product\ValueObjects\SkuPriceChange;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(InheritedPriceChangeResolver::class)]
final class InheritedPriceChangeResolverTest extends TestCase
{
    #[Test]
    public function a_new_parent_price_moves_only_the_variations_without_their_own(): void
    {
        $product = self::product(20.0, null, [
            self::variation(1, 'INHERITS', null, null),
            self::variation(2, 'OWN-PRICE', 25.0, null),
        ]);

        self::assertSame(
            [['INHERITS', 20.0, 30.0]],
            self::effectivePriceMoves($product, [self::change('PARENT', [20.0, null], [30.0, null])]),
        );
    }

    #[Test]
    public function a_new_parent_sale_price_moves_a_variation_that_has_its_own_price_but_inherits_the_sale(): void
    {
        $product = self::product(20.0, 15.0, [
            self::variation(1, 'OWN-PRICE', 25.0, null),
            self::variation(2, 'OWN-SALE', 25.0, 18.0),
        ]);

        self::assertSame(
            [['OWN-PRICE', 15.0, 12.0]],
            self::effectivePriceMoves($product, [self::change('PARENT', [20.0, 15.0], [20.0, 12.0])]),
        );
    }

    #[Test]
    public function ending_the_parent_sale_returns_an_inheriting_variation_to_its_full_price(): void
    {
        $product = self::product(20.0, 15.0, [self::variation(1, 'INHERITS', null, null)]);

        self::assertSame(
            [['INHERITS', 15.0, 20.0]],
            self::effectivePriceMoves($product, [self::change('PARENT', [20.0, 15.0], [20.0, null])]),
        );
    }

    #[Test]
    public function a_variation_changed_in_the_same_update_is_not_reported_twice(): void
    {
        $product = self::product(20.0, null, [self::variation(1, 'INHERITS', null, null)]);

        self::assertSame([], InheritedPriceChangeResolver::resolve($product, [
            self::change('PARENT', [20.0, null], [30.0, null]),
            self::change('INHERITS', [20.0, null], [22.0, null]),
        ]));
    }

    #[Test]
    public function a_variation_change_moves_no_other_sku(): void
    {
        $product = self::product(20.0, null, [
            self::variation(1, 'CHANGED', null, null),
            self::variation(2, 'INHERITS', null, null),
        ]);

        self::assertSame([], InheritedPriceChangeResolver::resolve($product, [
            self::change('CHANGED', [20.0, null], [22.0, null]),
        ]));
    }

    /**
     * @param list<SkuPriceChange> $changes
     *
     * @return list<array{string, float, float}>
     */
    private static function effectivePriceMoves(Product $product, array $changes): array
    {
        return \array_map(
            static fn(SkuPriceChange $change): array => [
                $change->sku->value,
                $change->previousPrices->effectivePrice()->toGross(),
                $change->newPrices->effectivePrice()->toGross(),
            ],
            InheritedPriceChangeResolver::resolve($product, $changes),
        );
    }

    /**
     * @param array{float, float|null} $previous
     * @param array{float, float|null} $new
     */
    private static function change(string $sku, array $previous, array $new): SkuPriceChange
    {
        return new SkuPriceChange(
            Sku::fromTrusted($sku),
            ProductRetailPricing::forMainProduct(...$previous),
            ProductRetailPricing::forMainProduct(...$new),
        );
    }

    /** @param list<ProductVariation> $variations */
    private static function product(float $price, ?float $salePrice, array $variations): Product
    {
        return new Product(
            id: 1,
            sku: 'PARENT',
            gtin: null,
            title: 'Test Product',
            description: null,
            slug: 'test-product',
            url: 'https://example.com/test',
            price: $price,
            costPrice: null,
            salePrice: $salePrice,
            comparePrice: null,
            stock: 10,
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

    private static function variation(int $id, string $sku, ?float $priceOverride, ?float $salePrice): ProductVariation
    {
        return new ProductVariation(
            id: $id,
            productExternalId: 1,
            sku: $sku,
            priceOverride: $priceOverride,
            costPrice: null,
            salePrice: $salePrice,
            stock: 10,
            weight: null,
            gtin: null,
            mpn: null,
            imageIndex: null,
        );
    }
}
