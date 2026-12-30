<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[CoversNothing]
final class ChangedRatingsViewTest extends TestCase
{
    use DatabaseTransactions;

    private const int CHANGED_PRODUCT = 2147480201;

    private const int BLANK_PRODUCT = 2147480202;

    #[Test]
    public function a_blank_average_rating_does_not_stop_other_products_being_listed(): void
    {
        self::insertProduct(self::BLANK_PRODUCT, ['average_rating' => '', 'num_ratings' => '0']);
        self::insertProductWithChangedRating();

        self::assertSame([self::CHANGED_PRODUCT => ['4.5000', 10]], self::changedRatings());
    }

    #[Test]
    public function a_blank_rating_count_does_not_stop_other_products_being_listed(): void
    {
        self::insertProduct(self::BLANK_PRODUCT, ['average_rating' => '0', 'num_ratings' => '']);
        self::insertProductWithChangedRating();

        self::assertSame([self::CHANGED_PRODUCT => ['4.5000', 10]], self::changedRatings());
    }

    #[Test]
    public function an_unrated_product_with_blank_rating_fields_is_not_listed(): void
    {
        self::insertProduct(self::BLANK_PRODUCT, ['average_rating' => '', 'num_ratings' => '']);

        self::assertSame([], self::changedRatings());
    }

    #[Test]
    public function a_product_with_a_blank_rating_is_listed_once_it_is_rated(): void
    {
        self::insertProduct(self::BLANK_PRODUCT, ['average_rating' => '', 'num_ratings' => '8']);
        self::insertRating(self::BLANK_PRODUCT, '4.2500', 8);

        self::assertSame([self::BLANK_PRODUCT => ['4.2500', 8]], self::changedRatings());
    }

    private static function insertProductWithChangedRating(): void
    {
        self::insertProduct(self::CHANGED_PRODUCT, ['average_rating' => '4.0000', 'num_ratings' => '9']);
        self::insertRating(self::CHANGED_PRODUCT, '4.5000', 10);
    }

    /**
     * @return array<int, array{string, int}>
     */
    private static function changedRatings(): array
    {
        return DB::table('catalog.products_with_changed_ratings')
            ->whereIn('product_id', [self::CHANGED_PRODUCT, self::BLANK_PRODUCT])
            ->get(['product_id', 'new_average', 'new_count'])
            ->mapWithKeys(static fn(object $row): array => [$row->product_id => [$row->new_average, $row->new_count]])
            ->all();
    }

    private static function insertRating(int $externalId, string $average, int $count): void
    {
        DB::table('reviews_io.product_ratings')->insert([
            'sku' => self::sku($externalId),
            'average_rating' => $average,
            'num_ratings' => $count,
            'created_at' => \now(),
            'updated_at' => \now(),
        ]);
    }

    /**
     * @param array<string, string> $customFields
     */
    private static function insertProduct(int $externalId, array $customFields): void
    {
        $now = \now();
        DB::table('shopwired.products')->insert([
            'external_id' => $externalId,
            'sku' => self::sku($externalId),
            'title' => 'Changed ratings product',
            'slug' => "changed-ratings-{$externalId}",
            'url' => "/changed-ratings-{$externalId}",
            'price' => '10.00',
            'stock' => 5,
            'is_active' => true,
            'vat_exclusive' => false,
            'category_ids' => \json_encode([]),
            'custom_fields' => \json_encode($customFields),
            'shopwired_created_at' => $now,
            'shopwired_updated_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private static function sku(int $externalId): string
    {
        return "CHANGED-RATING-{$externalId}";
    }
}
