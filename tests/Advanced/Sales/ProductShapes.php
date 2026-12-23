<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\ValueObjects\AbstractCustomFieldValue;
use App\Domain\Catalog\CustomFields\ValueObjects\ConfiguredFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldDefinition;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\CustomFields\ValueObjects\DateTimeCustomFieldValue;
use App\Domain\Catalog\CustomFields\ValueObjects\StringCustomFieldValue;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductLinks;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\ProductVariationView;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Catalog\Product\ValueObjects\ProductViewMeta;
use App\Domain\ValueObjects\Uuid;
use DateTimeImmutable;

/**
 * Turns a ProductState into the product and view the use cases read, and a synced product back into a ProductState.
 */
final class ProductShapes
{
    public const int PRODUCT_ID = 1001;

    private const int STOCK = 10;

    private const array VARIATIONS = [2001 => SaleSku::InheritingVariation, 2002 => SaleSku::PricedVariation];

    public static function state(Product $product): ProductState
    {
        $prices = [SaleSku::Parent->value => new SkuPrice($product->price, $product->salePrice)];
        foreach ($product->variations ?? [] as $variation) {
            $prices[(string) $variation->sku] = new SkuPrice($variation->priceOverride, $variation->salePrice);
        }

        /** @var array<string, string|int> $customFields */
        $customFields = $product->rawCustomFields;

        return new ProductState($prices, $product->categoryIds, $customFields);
    }

    public static function product(ProductState $state): Product
    {
        return new Product(
            id: self::PRODUCT_ID,
            sku: SaleSku::Parent->value,
            gtin: null,
            title: 'Sale product',
            description: null,
            slug: 'sale-product',
            url: 'https://example.com/sale-product',
            price: $state->basePrice(SaleSku::Parent),
            costPrice: null,
            salePrice: $state->price(SaleSku::Parent)->sale,
            comparePrice: null,
            stock: self::STOCK,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: $state->categoryIds,
            variations: \array_map(
                static fn(int $id, SaleSku $sku): ProductVariation => self::variation($state, $id, $sku),
                \array_keys(self::VARIATIONS),
                self::VARIATIONS,
            ),
            images: [],
            rawCustomFields: $state->customFields,
            customFields: self::customFields($state),
            rawFilters: [],
            filters: [],
            sortOrder: null,
            createdAt: self::createdAt(),
            updatedAt: self::createdAt(),
        );
    }

    /**
     * @param list<ProductInclude> $includes what the caller asked for; the rest is left out, as production does
     */
    public static function view(ProductState $state, array $includes): ProductView
    {
        $parent = SaleSku::Parent;
        $variations = \array_map(
            static fn(int $id, SaleSku $sku): ProductVariationView => self::variationView($state, $id, $sku),
            \array_keys(self::VARIATIONS),
            self::VARIATIONS,
        );

        return new ProductView(
            externalId: self::PRODUCT_ID,
            sku: $parent->value,
            gtin: null,
            title: 'Sale product',
            description: null,
            slug: 'sale-product',
            links: new ProductLinks('https://example.com/sale-product', 'https://example.com/edit'),
            price: $state->basePrice($parent),
            costPrice: null,
            salePrice: $state->salePrice($parent),
            rrp: null,
            effectivePrice: self::effectivePrice($state, $parent),
            isOnSale: $state->isOnSale($parent),
            profitMarginPercent: null,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            metaTitle: null,
            metaDescription: null,
            categoryIds: $state->categoryIds,
            variations: \in_array(ProductInclude::Variations, $includes, true) ? $variations : null,
            images: [],
            customFields: \in_array(ProductInclude::CustomFields, $includes, true) ? self::customFields($state) : CustomFieldValueList::empty(),
            filters: [],
            sortOrder: null,
            createdAt: self::createdAt(),
            updatedAt: self::createdAt(),
            meta: new ProductViewMeta($variations, null),
            hasAnySale: $state->onSaleSkus() !== [],
            parentAvailableStock: self::STOCK,
            parentPhysicalStock: self::STOCK,
            derivationVariations: $variations,
        );
    }

    private static function variation(ProductState $state, int $id, SaleSku $sku): ProductVariation
    {
        return new ProductVariation(
            id: $id,
            productExternalId: self::PRODUCT_ID,
            sku: $sku->value,
            priceOverride: $state->price($sku)->base,
            costPrice: null,
            salePrice: $state->price($sku)->sale,
            stock: self::STOCK,
            weight: null,
            gtin: null,
            mpn: null,
            imageIndex: null,
        );
    }

    private static function variationView(ProductState $state, int $id, SaleSku $sku): ProductVariationView
    {
        return new ProductVariationView(
            externalId: $id,
            sku: $sku->value,
            gtin: null,
            price: $state->basePrice($sku),
            costPrice: null,
            salePrice: $state->salePrice($sku),
            rrp: null,
            effectivePrice: self::effectivePrice($state, $sku),
            isOnSale: $state->isOnSale($sku),
            profitMarginPercent: null,
            availableStock: self::STOCK,
            physicalStock: self::STOCK,
            weight: null,
            vatExclusive: false,
            mpn: null,
            imageIndex: null,
            options: [],
            createdAt: self::createdAt(),
            updatedAt: self::createdAt(),
        );
    }

    private static function effectivePrice(ProductState $state, SaleSku $sku): float
    {
        return $state->isOnSale($sku) ? (float) $state->salePrice($sku) : $state->basePrice($sku);
    }

    private static function customFields(ProductState $state): CustomFieldValueList
    {
        return CustomFieldValueList::from(\array_map(
            static fn(string $name, string|int $value): AbstractCustomFieldValue => \is_int($value)
                ? DateTimeCustomFieldValue::fromTimestamp(self::definition($name, CustomFieldType::Date), $value)
                : new StringCustomFieldValue(self::definition($name, CustomFieldType::Text), $value),
            \array_keys($state->customFields),
            $state->customFields,
        ));
    }

    private static function definition(string $name, CustomFieldType $type): ConfiguredFieldDefinition
    {
        return new ConfiguredFieldDefinition(
            new Uuid('00000000-0000-4000-8000-000000000001'),
            new CustomFieldDefinition(1, $name, $type, null, CustomFieldItemType::Product, null, null),
            null,
            null,
        );
    }

    private static function createdAt(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-01-01');
    }
}
