<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Product\Resolvers;

use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Domain\Catalog\Product\Resolvers\SaleStateResolver;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Catalog\Product\ValueObjects\SaleStateCorrection;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SaleStateResolver::class)]
#[CoversClass(SaleStateCorrection::class)]
final class SaleStateResolverTest extends TestCase
{
    private const int SALE_CATEGORY = 900;

    private const int OTHER_CATEGORY = 5;

    /** Midnight in London, during British Summer Time. */
    private const int FIRST_OF_MAY = 1777590000;

    private const int FIRST_OF_JUNE = 1780268400;

    private const string HALF_PAST_MIDNIGHT_ON_THE_FIRST_OF_JUNE = '2026-05-31T23:30:00+00:00';

    private const int LAST_OF_JULY = 1785452400;

    private const array ON_SALE_CATEGORIES = [self::OTHER_CATEGORY, self::SALE_CATEGORY];

    private const array SHOWN_SALE = [
        SaleCustomField::DateStart->value => self::FIRST_OF_MAY,
        SaleCustomField::DateEnd->value => self::LAST_OF_JULY,
        SaleCustomField::Reason->value => 'Clearance',
        SaleCustomField::Comments->value => 'End of line',
        SaleCustomField::EndsStock->value => '10',
    ];

    /** @return iterable<string, array{Product, SaleSettings|null}> */
    public static function agreeingProducts(): iterable
    {
        yield 'on sale' => [self::onSale(), self::savedSale()];
        yield 'off sale, with no sale fields' => [self::offSale(), null];
        yield 'off sale, with empty sale fields' => [
            self::offSale(rawCustomFields: [SaleCustomField::DateStart->value => null, SaleCustomField::Reason->value => '']),
            null,
        ];
    }

    #[Test]
    #[DataProvider('agreeingProducts')]
    public function a_product_whose_sale_agrees_needs_no_correction(Product $product, ?SaleSettings $saved): void
    {
        self::assertTrue(self::resolve($product, $saved)->isEmpty());
    }

    /** @return iterable<string, array{Product, SaleSettings|null, SaleStateCorrection}> */
    public static function oneWrongPart(): iterable
    {
        yield 'on sale outside the category' => [
            self::onSale(categoryIds: [self::OTHER_CATEGORY]),
            self::savedSale(),
            self::correction(categoryIds: self::ON_SALE_CATEGORIES),
        ];
        yield 'off sale in the category' => [
            self::offSale(categoryIds: [self::SALE_CATEGORY, self::OTHER_CATEGORY]),
            null,
            self::correction(categoryIds: [self::OTHER_CATEGORY]),
        ];
        yield 'on sale without settings' => [self::onSale(), null, self::correction(missingSettings: self::savedSale())];
        yield 'off sale with settings' => [self::offSale(), self::savedSale(), self::correction(hasSettingsLeft: true)];

        $otherValues = [
            SaleCustomField::DateStart->value => self::FIRST_OF_JUNE,
            SaleCustomField::DateEnd->value => null,
            SaleCustomField::Reason->value => 'Flash sale',
            SaleCustomField::Comments->value => '',
            SaleCustomField::EndsStock->value => '11',
        ];
        foreach (self::SHOWN_SALE as $field => $saved) {
            yield "on sale with another {$field}" => [
                self::onSale(rawCustomFields: [...self::SHOWN_SALE, $field => $otherValues[$field]]),
                self::savedSale(),
                self::correction(customFields: [$field => $saved]),
            ];
            yield "off sale with {$field} left" => [
                self::offSale(rawCustomFields: [$field => $saved]),
                null,
                self::correction(customFields: [$field => '']),
            ];
        }
    }

    #[Test]
    #[DataProvider('oneWrongPart')]
    public function only_the_wrong_part_of_a_sale_is_corrected(Product $product, ?SaleSettings $saved, SaleStateCorrection $expected): void
    {
        self::assertSameCorrection($expected, self::resolve($product, $saved));
    }

    #[Test]
    public function settings_without_a_start_date_keep_the_start_date_already_shown(): void
    {
        $correction = self::resolve(self::onSale(), new SaleSettings(saleReason: 'Flash sale'));

        self::assertSame([
            SaleCustomField::Reason->value => 'Flash sale',
            SaleCustomField::Comments->value => '',
            SaleCustomField::DateEnd->value => '',
            SaleCustomField::EndsStock->value => '',
        ], $correction->customFields);
    }

    #[Test]
    public function a_sale_with_no_start_date_anywhere_starts_today_in_london(): void
    {
        $correction = self::resolve(
            self::onSale(rawCustomFields: [SaleCustomField::Reason->value => 'Flash sale']),
            new SaleSettings(saleReason: 'Flash sale'),
        );

        self::assertSame([SaleCustomField::DateStart->value => self::FIRST_OF_JUNE], $correction->customFields);
    }

    #[Test]
    public function a_start_date_in_the_settings_replaces_the_one_already_shown(): void
    {
        $correction = self::resolve(self::onSale(), self::savedSale(startDate: '2026-06-01'));

        self::assertSame([SaleCustomField::DateStart->value => self::FIRST_OF_JUNE], $correction->customFields);
    }

    /** @return iterable<string, array{string|int}> */
    public static function otherWaysToStoreTheFirstOfMay(): iterable
    {
        yield 'a date' => ['2026-05-01'];
        yield 'midnight in London, written in UTC' => ['2026-04-30T23:00:00+00:00'];
        yield 'an hour later in the day' => [self::FIRST_OF_MAY + 3600];
        yield 'the last second of the day' => [self::FIRST_OF_MAY + 86399];
    }

    #[Test]
    #[DataProvider('otherWaysToStoreTheFirstOfMay')]
    public function the_same_sale_day_stored_another_way_is_not_a_difference(string|int $stored): void
    {
        $product = self::onSale(rawCustomFields: [...self::SHOWN_SALE, SaleCustomField::DateStart->value => $stored]);

        self::assertTrue(self::resolve($product, self::savedSale())->isEmpty());
    }

    #[Test]
    public function the_same_sale_end_day_stored_as_a_date_is_not_a_difference(): void
    {
        $product = self::onSale(rawCustomFields: [...self::SHOWN_SALE, SaleCustomField::DateEnd->value => '2026-07-31']);

        self::assertTrue(self::resolve($product, self::savedSale())->isEmpty());
    }

    #[Test]
    public function a_date_cut_down_to_its_year_is_replaced(): void
    {
        $product = self::onSale(rawCustomFields: [...self::SHOWN_SALE, SaleCustomField::DateEnd->value => 2026]);

        self::assertSame(
            [SaleCustomField::DateEnd->value => self::LAST_OF_JULY],
            self::resolve($product, self::savedSale())->customFields,
        );
    }

    #[Test]
    public function a_missing_settings_row_is_filled_from_the_fields_shown(): void
    {
        $correction = self::resolve(self::onSale(), saved: null);

        self::assertNotNull($correction->missingSettings);
        self::assertSame(self::SHOWN_SALE, self::inFieldOrder(
            SaleSettings::toCustomFieldsArray($correction->missingSettings, new DateTimeImmutable('2026-01-01')),
        ));
    }

    #[Test]
    public function a_sale_with_no_settings_and_no_reason_shown_gets_a_fallback_reason(): void
    {
        $product = self::onSale(rawCustomFields: [SaleCustomField::DateStart->value => self::FIRST_OF_MAY]);

        $correction = self::resolve($product, saved: null);

        self::assertSame('Reconciliation', $correction->missingSettings?->saleReason);
        self::assertSame([SaleCustomField::Reason->value => 'Reconciliation'], $correction->customFields);
    }

    #[Test]
    public function a_sale_on_a_variation_without_a_sku_counts_as_a_sale(): void
    {
        $variation = new ProductVariation(
            id: 1,
            productExternalId: 42,
            sku: null,
            priceOverride: null,
            costPrice: null,
            salePrice: 15.0,
            stock: 1,
            weight: null,
            gtin: null,
            mpn: null,
            imageIndex: null,
        );
        $product = self::product(null, self::ON_SALE_CATEGORIES, self::SHOWN_SALE, [$variation]);

        self::assertTrue(self::resolve($product, self::savedSale())->isEmpty());
    }

    private static function resolve(Product $product, ?SaleSettings $saved): SaleStateCorrection
    {
        return new SaleStateResolver()->resolve($product, $saved, self::SALE_CATEGORY, new DateTimeImmutable(self::HALF_PAST_MIDNIGHT_ON_THE_FIRST_OF_JUNE));
    }

    private static function savedSale(string $startDate = '2026-05-01'): SaleSettings
    {
        return new SaleSettings(
            saleReason: 'Clearance',
            saleComments: 'End of line',
            saleStartDate: new DateTimeImmutable($startDate),
            saleEndDate: new DateTimeImmutable('2026-07-31'),
            saleEndsStock: 10,
        );
    }

    /**
     * @param list<int>|null $categoryIds
     * @param array<string, string|int> $customFields
     */
    private static function correction(
        ?array $categoryIds = null,
        array $customFields = [],
        ?SaleSettings $missingSettings = null,
        bool $hasSettingsLeft = false,
    ): SaleStateCorrection {
        return new SaleStateCorrection($categoryIds, $customFields, $missingSettings, $hasSettingsLeft);
    }

    private static function assertSameCorrection(SaleStateCorrection $expected, SaleStateCorrection $actual): void
    {
        self::assertSame(self::describe($expected), self::describe($actual));
    }

    /**
     * @return array<string, mixed>
     */
    private static function describe(SaleStateCorrection $correction): array
    {
        return [
            'categories' => $correction->categoryIds,
            'fields' => $correction->customFields,
            'missing settings' => $correction->missingSettings === null
                ? null
                : self::inFieldOrder(SaleSettings::toCustomFieldsArray($correction->missingSettings, new DateTimeImmutable('2026-01-01'))),
            'settings left' => $correction->hasSettingsLeft,
        ];
    }

    /**
     * @param array<string, string|int> $fields
     *
     * @return array<string, string|int>
     */
    private static function inFieldOrder(array $fields): array
    {
        return [...SaleCustomField::emptyValues(), ...$fields];
    }

    /**
     * @param list<int> $categoryIds
     * @param array<string, mixed> $rawCustomFields
     */
    private static function onSale(array $categoryIds = self::ON_SALE_CATEGORIES, array $rawCustomFields = self::SHOWN_SALE): Product
    {
        return self::product(15.0, $categoryIds, $rawCustomFields);
    }

    /**
     * @param list<int> $categoryIds
     * @param array<string, mixed> $rawCustomFields
     */
    private static function offSale(array $categoryIds = [self::OTHER_CATEGORY], array $rawCustomFields = []): Product
    {
        return self::product(null, $categoryIds, $rawCustomFields);
    }

    /**
     * @param list<int> $categoryIds
     * @param array<string, mixed> $rawCustomFields
     * @param list<ProductVariation>|null $variations
     */
    private static function product(?float $salePrice, array $categoryIds, array $rawCustomFields, ?array $variations = null): Product
    {
        return new Product(
            id: 42,
            sku: 'SALE',
            gtin: null,
            title: 'Sale product',
            description: null,
            slug: 'sale-product',
            url: '/sale-product',
            price: 20.0,
            costPrice: null,
            salePrice: $salePrice,
            comparePrice: null,
            stock: 1,
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            weight: null,
            metaTitle: null,
            metaDescription: null,
            categoryIds: $categoryIds,
            variations: $variations,
            images: [],
            rawCustomFields: $rawCustomFields,
            customFields: CustomFieldValueList::empty(),
            rawFilters: [],
            filters: [],
            sortOrder: null,
            createdAt: new DateTimeImmutable('2026-01-01'),
            updatedAt: new DateTimeImmutable('2026-01-01'),
        );
    }
}
