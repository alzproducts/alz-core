<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Catalog\Product\ValueObjects\ProductImageLayout;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProductImageLayout::class)]
final class ProductImageLayoutTest extends TestCase
{
    #[Test]
    public function from_listing_keeps_distinct_positions(): void
    {
        $layout = ProductImageLayout::fromListing([self::image(11, 3), self::image(12, 7)], []);

        self::assertSame([11 => 3, 12 => 7], self::positions($layout->images));
    }

    #[Test]
    public function from_listing_renumbers_shared_positions_by_place_in_the_list(): void
    {
        $layout = ProductImageLayout::fromListing([
            self::image(11, 5, 'Front'),
            self::image(12, 5, 'Side'),
            self::image(13, 9, 'Back'),
        ], []);

        self::assertSame([
            self::imageData(11, 0, 'Front'),
            self::imageData(12, 1, 'Side'),
            self::imageData(13, 2, 'Back'),
        ], self::toArrays($layout->images));
    }

    #[Test]
    public function from_listing_links_each_variation_to_its_image_and_leaves_out_one_without(): void
    {
        $layout = ProductImageLayout::fromListing(
            [self::image(11, 0), self::image(12, 1)],
            [self::variation(101, 2), self::variation(102, null), self::variation(103, 1)],
        );

        self::assertSame([101 => 12, 103 => 11], $layout->variationImageIds);
    }

    #[Test]
    public function image_returns_the_known_image_and_null_for_an_unknown_id(): void
    {
        $second = self::image(12, 1);
        $layout = new ProductImageLayout([self::image(11, 0), $second], []);

        self::assertSame($second, $layout->image(12));
        self::assertNull($layout->image(99));
    }

    #[Test]
    public function with_replacement_puts_the_new_image_in_the_old_position_and_moves_the_variation_links(): void
    {
        $layout = new ProductImageLayout(
            [self::image(11, 2, 'Front'), self::image(12, 4, 'Side')],
            [101 => 12, 102 => 11, 103 => 12],
        );

        $replaced = $layout->withReplacement(12, 20, 'https://example.com/new.jpg', 'New side');

        self::assertSame([
            self::imageData(11, 2, 'Front'),
            ['id' => 20, 'url' => 'https://example.com/new.jpg', 'description' => 'New side', 'sort_order' => 4],
        ], self::toArrays($replaced->images));
        self::assertSame([101 => 20, 102 => 11, 103 => 20], $replaced->variationImageIds);
    }

    #[Test]
    public function with_replacement_keeps_the_old_alt_text_only_when_the_new_one_is_null(): void
    {
        $layout = new ProductImageLayout([self::image(11, 0, 'Old text')], []);
        $url = 'https://example.com/new.jpg';

        self::assertSame('Old text', $layout->withReplacement(11, 20, $url, null)->image(20)?->description);
        self::assertSame('', $layout->withReplacement(11, 20, $url, '')->image(20)?->description);
    }

    #[Test]
    public function images_out_of_place_lists_the_moved_images_lowest_first_and_leaves_out_an_unknown_one(): void
    {
        $layout = new ProductImageLayout([self::image(11, 0), self::image(12, 1), self::image(13, 2)], []);

        $outOfPlace = $layout->imagesOutOfPlace([
            self::image(11, 0),
            self::image(13, 1, 'Back'),
            self::image(12, 2, 'Side'),
            self::image(99, 3),
        ]);

        self::assertSame(
            [self::imageData(12, 1, 'Side'), self::imageData(13, 2, 'Back')],
            self::toArrays($outOfPlace),
        );
    }

    #[Test]
    public function variations_to_relink_returns_only_the_variations_whose_image_position_is_wrong(): void
    {
        $layout = new ProductImageLayout(
            [self::image(11, 0), self::image(12, 1), self::image(13, 2)],
            [101 => 11, 102 => 12, 103 => 13, 104 => 50],
        );

        $relinks = $layout->variationsToRelink(
            [self::image(13, 0), self::image(12, 1), self::image(11, 2)],
            [
                self::variation(101, 1),
                self::variation(102, 1),
                self::variation(103, null),
                self::variation(104, 2),
                self::variation(105, 3),
            ],
        );

        self::assertSame([102 => 2, 103 => 3], $relinks);
    }

    private static function image(int $id, int $position, ?string $altText = null): ProductImage
    {
        return ProductImage::fromArray(self::imageData($id, $position, $altText));
    }

    /**
     * @return array{id: int, url: string, description: string|null, sort_order: int}
     */
    private static function imageData(int $id, int $position, ?string $altText = null): array
    {
        return [
            'id' => $id,
            'url' => "https://example.com/{$id}.jpg",
            'description' => $altText,
            'sort_order' => $position,
        ];
    }

    private static function variation(int $id, ?int $imageIndex): ProductVariation
    {
        return new ProductVariation(
            id: $id,
            productExternalId: 12345,
            sku: "VAR-{$id}",
            priceOverride: 29.99,
            costPrice: 15.00,
            salePrice: null,
            stock: 10,
            weight: null,
            gtin: null,
            mpn: null,
            imageIndex: $imageIndex,
            options: [],
        );
    }

    /**
     * @param list<ProductImage> $images
     *
     * @return array<int, int>
     */
    private static function positions(array $images): array
    {
        return \array_column($images, 'sortOrder', 'id');
    }

    /**
     * @param list<ProductImage> $images
     *
     * @return list<array{id: int, url: string, description: string|null, sort_order: int}>
     */
    private static function toArrays(array $images): array
    {
        return \array_map(static fn(ProductImage $image): array => $image->toArray(), $images);
    }
}
