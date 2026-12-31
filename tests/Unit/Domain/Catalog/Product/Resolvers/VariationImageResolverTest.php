<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Product\Resolvers;

use App\Domain\Catalog\Product\Resolvers\VariationImageResolver;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(VariationImageResolver::class)]
final class VariationImageResolverTest extends TestCase
{
    private VariationImageResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolver = new VariationImageResolver();
    }

    #[Test]
    public function it_returns_null_when_variation_has_no_image_index(): void
    {
        $variation = self::createVariation(imageIndex: null);
        $parentImages = self::createImages(3);

        $result = $this->resolver->resolve($variation, $parentImages);

        self::assertNull($result);
    }

    #[Test]
    public function it_returns_null_when_parent_has_no_images(): void
    {
        $variation = self::createVariation(imageIndex: 1);
        $parentImages = [];

        $result = $this->resolver->resolve($variation, $parentImages);

        self::assertNull($result);
    }

    #[Test]
    public function it_converts_one_based_index_to_zero_based_for_first_image(): void
    {
        $variation = self::createVariation(imageIndex: 1);
        $parentImages = self::createImages(3);

        $result = $this->resolver->resolve($variation, $parentImages);

        self::assertNotNull($result);
        self::assertSame('https://example.com/image-0.jpg', $result->url);
    }

    #[Test]
    public function it_converts_one_based_index_to_zero_based_for_second_image(): void
    {
        $variation = self::createVariation(imageIndex: 2);
        $parentImages = self::createImages(3);

        $result = $this->resolver->resolve($variation, $parentImages);

        self::assertNotNull($result);
        self::assertSame('https://example.com/image-1.jpg', $result->url);
    }

    #[Test]
    public function it_converts_one_based_index_to_zero_based_for_last_image(): void
    {
        $variation = self::createVariation(imageIndex: 3);
        $parentImages = self::createImages(3);

        $result = $this->resolver->resolve($variation, $parentImages);

        self::assertNotNull($result);
        self::assertSame('https://example.com/image-2.jpg', $result->url);
    }

    #[Test]
    public function it_returns_null_when_index_is_zero(): void
    {
        $variation = self::createVariation(imageIndex: 0);
        $parentImages = self::createImages(3);

        $result = $this->resolver->resolve($variation, $parentImages);

        self::assertNull($result);
    }

    #[Test]
    public function it_returns_null_when_index_exceeds_array_bounds(): void
    {
        $variation = self::createVariation(imageIndex: 5);
        $parentImages = self::createImages(3);

        $result = $this->resolver->resolve($variation, $parentImages);

        self::assertNull($result);
    }

    #[Test]
    public function it_returns_null_when_index_equals_array_length_plus_one(): void
    {
        $variation = self::createVariation(imageIndex: 4);
        $parentImages = self::createImages(3);

        $result = $this->resolver->resolve($variation, $parentImages);

        self::assertNull($result);
    }

    #[Test]
    public function resolve_url_returns_url_string_directly(): void
    {
        $variation = self::createVariation(imageIndex: 2);
        $parentImages = self::createImages(3);

        $result = $this->resolver->resolveUrl($variation, $parentImages);

        self::assertSame('https://example.com/image-1.jpg', $result);
    }

    #[Test]
    public function resolve_url_returns_null_when_no_image(): void
    {
        $variation = self::createVariation(imageIndex: null);
        $parentImages = self::createImages(3);

        $result = $this->resolver->resolveUrl($variation, $parentImages);

        self::assertNull($result);
    }

    #[Test]
    public function it_handles_single_image_array(): void
    {
        $variation = self::createVariation(imageIndex: 1);
        $parentImages = self::createImages(1);

        $result = $this->resolver->resolve($variation, $parentImages);

        self::assertNotNull($result);
        self::assertSame('https://example.com/image-0.jpg', $result->url);
    }

    #[Test]
    public function it_returns_null_for_negative_image_index(): void
    {
        $variation = self::createVariation(imageIndex: -1);
        $parentImages = self::createImages(3);

        $result = $this->resolver->resolve($variation, $parentImages);

        self::assertNull($result);
    }

    #[Test]
    public function variations_showing_lists_only_the_variations_that_show_one_of_the_images(): void
    {
        $withoutImage = self::createVariation(imageIndex: null);
        $showsFirst = self::createVariation(imageIndex: 1);
        $showsSecond = self::createVariation(imageIndex: 2);
        $showsThird = self::createVariation(imageIndex: 3);

        $showing = $this->resolver->variationsShowing(
            [11, 13],
            [$withoutImage, $showsFirst, $showsSecond, $showsThird],
            \array_map(
                static fn(int $id): ProductImage => new ProductImage($id, "https://example.com/{$id}.jpg", null, $id),
                [11, 12, 13],
            ),
        );

        self::assertSame([$showsFirst, $showsThird], $showing);
    }

    private static function createVariation(?int $imageIndex): ProductVariation
    {
        return new ProductVariation(
            id: 1001,
            productExternalId: 12345,
            sku: 'VAR-001',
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
     * @return list<ProductImage>
     */
    private static function createImages(int $count): array
    {
        $images = [];
        for ($i = 0; $i < $count; $i++) {
            $images[] = new ProductImage(
                id: $i + 1,
                url: "https://example.com/image-{$i}.jpg",
                description: null,
                sortOrder: $i,
            );
        }

        return $images;
    }
}
