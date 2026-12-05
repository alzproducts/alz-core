<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\Product\ValueObjects\ProductRating;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProductRating::class)]
final class ProductRatingTest extends TestCase
{
    #[Test]
    public function it_creates_a_valid_instance_on_happy_path(): void
    {
        $sku = 'SKU-123-ABC';
        $averageRating = 4.7;
        $numRatings = 150;

        $productRating = new ProductRating($sku, $averageRating, $numRatings);

        self::assertSame($sku, $productRating->sku);
        self::assertSame($averageRating, $productRating->averageRating);
        self::assertSame($numRatings, $productRating->numRatings);
    }

    #[Test]
    public function it_allows_boundary_values(): void
    {
        $ratingAtLowerBoundary = new ProductRating('SKU-LOWER', 0.0, 10);
        $ratingAtUpperBoundary = new ProductRating('SKU-UPPER', 5.0, 20);
        $ratingWithZeroRatings = new ProductRating('SKU-ZERO', 0.0, 0);

        self::assertSame(0.0, $ratingAtLowerBoundary->averageRating);
        self::assertSame(5.0, $ratingAtUpperBoundary->averageRating);
        self::assertSame(0, $ratingWithZeroRatings->numRatings);
        self::assertSame(0.0, $ratingWithZeroRatings->averageRating, 'A product with zero ratings should logically have an average rating of 0.');
    }

    /**
     * @param array<string, mixed> $invalidData
     */
    #[Test]
    #[DataProvider('invalidConstructorArgumentsProvider')]
    public function it_throws_exception_for_invalid_constructor_arguments(array $invalidData, string $expectedExceptionMessage): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedExceptionMessage);

        $data = \array_merge([
            'sku' => 'VALID-SKU',
            'averageRating' => 4.5,
            'numRatings' => 100,
        ], $invalidData);

        new ProductRating(...$data);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidConstructorArgumentsProvider(): array
    {
        return [
            'sku is empty' => [['sku' => ''], 'SKU cannot be empty'],
            'averageRating is negative' => [['averageRating' => -0.1], 'Average rating cannot be negative'],
            'averageRating exceeds 5' => [['averageRating' => 5.001], 'Average rating cannot exceed 5'],
            'numRatings is negative' => [['numRatings' => -1], 'Number of ratings cannot be negative'],
        ];
    }

    #[Test]
    public function it_accepts_sku_with_utf8_characters(): void
    {
        $sku = 'SKU-ÄÖÜ-123';

        $productRating = new ProductRating($sku, 5.0, 1);

        self::assertSame($sku, $productRating->sku);
    }

    #[Test]
    public function it_accepts_non_empty_whitespace_sku_due_to_webmozart_assert_behavior(): void
    {
        $whitespaceSku = '   ';

        $productRating = new ProductRating($whitespaceSku, 3.0, 5);

        self::assertSame($whitespaceSku, $productRating->sku);
    }
}
