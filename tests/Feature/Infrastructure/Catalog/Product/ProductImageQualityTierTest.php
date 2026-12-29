<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Product;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\AddsProductImageMasters;
use Tests\TestCase;

#[CoversNothing]
final class ProductImageQualityTierTest extends TestCase
{
    use AddsProductImageMasters;
    use DatabaseTransactions;

    /** @return iterable<string, array{int, int, string}> */
    public static function sizes(): iterable
    {
        yield '2048 px wide' => [2048, 500, 'good'];
        yield '2048 px high' => [500, 2048, 'good'];
        yield '2047 px' => [2047, 2047, 'acceptable'];
        yield '1000 px' => [1000, 400, 'acceptable'];
        yield '999 px' => [999, 999, 'poor'];
    }

    #[Test]
    #[DataProvider('sizes')]
    public function the_longest_side_sets_the_tier(int $width, int $height, string $tier): void
    {
        $imageId = $this->productImage(9201);

        $this->addMaster($imageId, version: 1, width: $width, height: $height);

        self::assertSame($tier, DB::table('catalog.product_image_masters')->where('product_image_id', $imageId->value)->value('quality_tier'));
    }
}
