<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\Product\Enums\FreeDeliveryType;
use App\Domain\Catalog\Product\ValueObjects\ProductVariationView;
use App\Domain\Catalog\Product\ValueObjects\VariationLinks;
use App\Domain\Catalog\Product\ValueObjects\VariationListItem;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(VariationListItem::class)]
final class VariationListItemTest extends TestCase
{
    #[Test]
    public function it_returns_null_when_image_index_is_null(): void
    {
        $result = VariationListItem::resolveImage(null, self::createImages(3));

        self::assertNull($result);
    }

    #[Test]
    public function it_returns_null_when_parent_images_are_empty(): void
    {
        $result = VariationListItem::resolveImage(1, []);

        self::assertNull($result);
    }

    #[Test]
    public function it_resolves_first_image_for_index_one(): void
    {
        $result = VariationListItem::resolveImage(1, self::createImages(3));

        self::assertNotNull($result);
        self::assertSame('https://example.com/image-1.jpg', $result->url);
    }

    #[Test]
    public function it_resolves_second_image_for_index_two(): void
    {
        $result = VariationListItem::resolveImage(2, self::createImages(3));

        self::assertNotNull($result);
        self::assertSame('https://example.com/image-2.jpg', $result->url);
    }

    #[Test]
    public function it_resolves_last_image_for_index_equal_to_array_length(): void
    {
        $result = VariationListItem::resolveImage(3, self::createImages(3));

        self::assertNotNull($result);
        self::assertSame('https://example.com/image-3.jpg', $result->url);
    }

    #[Test]
    public function it_hydrates_product_image_from_raw_array_keys(): void
    {
        $images = [
            ['id' => 42, 'url' => 'https://cdn.example.com/front.jpg', 'description' => 'Front view', 'sort_order' => 7],
        ];

        $result = VariationListItem::resolveImage(1, $images);

        self::assertNotNull($result);
        self::assertSame('https://cdn.example.com/front.jpg', $result->url);
        self::assertSame('Front view', $result->description);
    }

    #[Test]
    public function it_returns_null_when_index_is_zero(): void
    {
        $result = VariationListItem::resolveImage(0, self::createImages(3));

        self::assertNull($result);
    }

    #[Test]
    public function it_returns_null_when_index_is_negative(): void
    {
        $result = VariationListItem::resolveImage(-1, self::createImages(3));

        self::assertNull($result);
    }

    #[Test]
    public function it_returns_null_when_index_exceeds_array_length(): void
    {
        $result = VariationListItem::resolveImage(5, self::createImages(3));

        self::assertNull($result);
    }

    /**
     * @return iterable<string, array{?FreeDeliveryType, bool}>
     */
    public static function freeDeliveryCases(): iterable
    {
        yield 'standard' => [FreeDeliveryType::Standard, true];
        yield 'express' => [FreeDeliveryType::Express, true];
        yield 'none' => [FreeDeliveryType::None, false];
        yield 'null' => [null, false];
    }

    #[Test]
    #[DataProvider('freeDeliveryCases')]
    public function it_derives_has_free_delivery_from_the_free_delivery_type(
        ?FreeDeliveryType $freeDelivery,
        bool $expected,
    ): void {
        $item = self::createItem(freeDelivery: $freeDelivery);

        self::assertSame($expected, $item->hasFreeDelivery);
    }

    #[Test]
    public function it_wraps_main_category_ids_as_int_ids_in_order(): void
    {
        $item = self::createItem(mainCategoryIds: [7, 3]);

        self::assertContainsOnlyInstancesOf(IntId::class, $item->mainCategoryIds);
        self::assertSame([7, 3], \array_map(static fn(IntId $id): int => $id->value, $item->mainCategoryIds));
    }

    /**
     * @param list<int> $mainCategoryIds
     */
    private static function createItem(
        ?FreeDeliveryType $freeDelivery = null,
        array $mainCategoryIds = [],
    ): VariationListItem {
        return new VariationListItem(
            variation: new ProductVariationView(
                externalId: 100,
                sku: null,
                gtin: null,
                price: 50.00,
                costPrice: null,
                salePrice: null,
                rrp: null,
                effectivePrice: 50.00,
                isOnSale: false,
                profitMarginPercent: null,
                availableStock: 5,
                physicalStock: 5,
                weight: null,
                vatExclusive: false,
                mpn: null,
                imageIndex: null,
                options: [],
                createdAt: new DateTimeImmutable('2024-01-01'),
                updatedAt: new DateTimeImmutable('2024-01-01'),
            ),
            parentExternalId: 10,
            variationTitle: 'Red',
            links: new VariationLinks('https://example.com/product', 'https://admin.example.com/product/10', null),
            isActive: true,
            vatExclusive: false,
            vatRelief: false,
            freeDelivery: $freeDelivery,
            mainCategoryIds: $mainCategoryIds,
        );
    }

    /**
     * @return list<array{id: int, url: string, description: string|null, sort_order: int}>
     */
    private static function createImages(int $count): array
    {
        $images = [];
        for ($i = 1; $i <= $count; $i++) {
            $images[] = [
                'id' => $i,
                'url' => "https://example.com/image-{$i}.jpg",
                'description' => null,
                'sort_order' => $i,
            ];
        }

        return $images;
    }
}
