<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Resolvers;

use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Catalog\Product\ValueObjects\SaleStateCorrection;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The one rule for a product's sale: its price says whether it is on sale, and its category, sale fields and saved settings must follow.
 */
final readonly class SaleStateResolver
{
    private const string REASON_WHEN_NONE_IS_SHOWN = 'Reconciliation';

    public function resolve(Product $product, ?SaleSettings $saved, int $saleCategoryId, DateTimeImmutable $now): SaleStateCorrection
    {
        // intentional: the raw fields, as a product read live from ShopWired has no typed ones.
        $shown = SaleSettings::fromRawCustomFieldsOrReason($product->rawCustomFields, self::REASON_WHEN_NONE_IS_SHOWN);
        $isOnSale = self::isOnSale($product);

        $wantedFields = $isOnSale
            ? SaleSettings::toCustomFieldsArray($saved ?? $shown, addedToSaleOn: $shown->saleStartDate ?? $now->setTimezone(new DateTimeZone(SaleSettings::DATE_TIMEZONE)))
            : SaleCustomField::emptyValues();

        return new SaleStateCorrection(
            categoryIds: self::correctCategories($product->categoryIds, $saleCategoryId, $isOnSale),
            customFields: self::wrongFields($wantedFields, $product->rawCustomFields, $shown),
            missingSettings: $isOnSale && $saved === null ? $shown : null,
            hasSettingsLeft: ! $isOnSale && $saved !== null,
        );
    }

    private static function isOnSale(Product $product): bool
    {
        return $product->isOnSale()
            || ProductVariation::anyOnSale($product->variations ?? [], $product->price, $product->salePrice);
    }

    /**
     * @param list<int> $categoryIds
     *
     * @return list<int>|null
     */
    private static function correctCategories(array $categoryIds, int $saleCategoryId, bool $isOnSale): ?array
    {
        if (\in_array($saleCategoryId, $categoryIds, true) === $isOnSale) {
            return null;
        }

        return $isOnSale
            ? [...$categoryIds, $saleCategoryId]
            : \array_values(\array_diff($categoryIds, [$saleCategoryId]));
    }

    /**
     * @param array<string, string|int> $wantedFields
     * @param array<string, mixed> $rawCustomFields
     *
     * @return array<string, string|int>
     */
    private static function wrongFields(array $wantedFields, array $rawCustomFields, SaleSettings $shown): array
    {
        $shownDates = \array_filter([
            SaleCustomField::DateStart->value => $shown->saleStartDate,
            SaleCustomField::DateEnd->value => $shown->saleEndDate,
        ]);
        $shownFields = [...$rawCustomFields, ...\array_map(SaleSettings::toShopwiredDate(...), $shownDates)];

        return \array_filter(
            $wantedFields,
            static fn(string|int $wanted, string $field): bool => ($shownFields[$field] ?? '') !== $wanted,
            \ARRAY_FILTER_USE_BOTH,
        );
    }
}
