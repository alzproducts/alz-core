<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Controllers\ProductImages;

use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Application\Contracts\Catalog\ProductImageRepositoryInterface;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Concerns\AddsProductImageMasters;
use Tests\Feature\Concerns\SeedsShopwiredProductSkus;
use Tests\Feature\Concerns\SendsRoleTokens;
use Tests\TestCase;

#[CoversNothing]
final class ImageQualityReportTest extends TestCase
{
    use AddsProductImageMasters;
    use DatabaseTransactions;
    use SeedsShopwiredProductSkus;
    use SendsRoleTokens;

    private const string URL = '/api/reports/image-quality';

    private const int FIRST = 2147467001;

    private const int SECOND = 2147467002;

    private const int THIRD = 2147467003;

    private const string SNAPSHOT_DATE = '2099-01-01';

    private const array UPLOADED_GOOD = [2400, 2400, ProductImageMasterSource::Uploaded];

    private int $nextShopwiredExternalId = self::FIRST;

    private int $nextShopwiredImageId = 990_001;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeSupabaseJwks();
        // intentional: a developer's database holds products of its own, which would join the rows and the progress numbers.
        DB::table('shopwired.products')->update(['is_active' => false]);
        foreach (['First', 'Second', 'Third'] as $title) {
            $this->product("IQR-{$title}", $title);
        }
    }

    #[Test]
    public function a_product_with_a_499_px_side_comes_before_a_more_popular_one_with_a_600_px_side(): void
    {
        $this->givenImages(self::FIRST, [600, 600, ProductImageMasterSource::Uploaded]);
        $this->givenImages(self::SECOND, [600, 500, ProductImageMasterSource::Uploaded]);
        $this->givenImages(self::THIRD, self::UPLOADED_GOOD, [1200, 499, ProductImageMasterSource::Uploaded]);
        $this->givenPopularityRanks([self::FIRST => 1, self::SECOND => 2, self::THIRD => 3]);

        $this->assertSame([self::THIRD, self::FIRST, self::SECOND], $this->productIds());
    }

    #[Test]
    public function products_of_the_same_urgency_come_in_popularity_order_with_unranked_ones_last(): void
    {
        foreach ([self::FIRST, self::SECOND, self::THIRD] as $product) {
            $this->givenImages($product, [600, 600, ProductImageMasterSource::Uploaded]);
        }
        $this->givenPopularityRanks([self::SECOND => 9, self::THIRD => 2]);

        $this->assertSame([self::THIRD, self::SECOND, self::FIRST], $this->productIds());
    }

    #[Test]
    public function the_tier_filter_returns_only_products_whose_lowest_tier_matches(): void
    {
        $this->givenImages(self::FIRST, [600, 600, ProductImageMasterSource::Uploaded], [1200, 1200, ProductImageMasterSource::Uploaded]);
        $this->givenImages(self::SECOND, [1200, 1200, ProductImageMasterSource::Uploaded], self::UPLOADED_GOOD, null);
        $this->givenImages(self::THIRD, [2400, 2400, ProductImageMasterSource::Imported]);

        $this->assertSame([self::FIRST], $this->productIds('?tier=poor'));
        $this->assertSame([self::SECOND], $this->productIds('?tier=acceptable'));
        $this->assertSame([self::THIRD], $this->productIds('?tier=good'));
        $this->assertSame(
            ['images' => 6, 'images_with_uploaded_master' => 4, 'images_with_side_under_500' => 0],
            $this->report('?tier=poor')->json('progress'),
        );
        $this->asRole('admin')->getJson(self::URL . '?tier=awful')->assertUnprocessable();
    }

    #[Test]
    public function inactive_products_are_left_out_of_the_rows_and_the_progress_numbers(): void
    {
        $this->givenImages(self::FIRST, [600, 600, ProductImageMasterSource::Uploaded]);
        $this->givenImages(self::SECOND, [499, 499, ProductImageMasterSource::Uploaded]);
        DB::table('shopwired.products')->where('external_id', self::SECOND)->update(['is_active' => false]);

        $report = $this->report();

        $this->assertSame([self::FIRST], $report->json('data.*.product_id'));
        $this->assertSame(['images' => 1, 'images_with_uploaded_master' => 1, 'images_with_side_under_500' => 0], $report->json('progress'));
    }

    #[Test]
    public function the_progress_counts_uploaded_masters_but_not_imported_ones(): void
    {
        $this->givenImages(
            self::FIRST,
            self::UPLOADED_GOOD,
            [499, 800, ProductImageMasterSource::Uploaded],
            [800, 499, ProductImageMasterSource::Imported],
            null,
        );
        $this->givenImages(self::SECOND, self::UPLOADED_GOOD, [500, 500, ProductImageMasterSource::Imported]);

        $this->assertSame(['images' => 6, 'images_with_uploaded_master' => 3, 'images_with_side_under_500' => 2], $this->report()->json('progress'));
    }

    #[Test]
    public function only_the_newest_master_of_an_image_counts(): void
    {
        [$replaced] = $this->givenImages(self::FIRST, [400, 400, ProductImageMasterSource::Imported], [1200, 1200, ProductImageMasterSource::Uploaded]);
        $this->addMaster($replaced, version: 2, width: 2400, height: 2400);

        $report = $this->report();

        $this->assertSame([1], $report->json('data.*.images_needing_work'));
        $this->assertSame(['images' => 2, 'images_with_uploaded_master' => 2, 'images_with_side_under_500' => 0], $report->json('progress'));
    }

    #[Test]
    public function a_row_shows_the_smallest_master_of_the_lowest_tier_and_the_first_image(): void
    {
        $this->givenImages(
            self::FIRST,
            self::UPLOADED_GOOD,
            [1000, 300, ProductImageMasterSource::Uploaded],
            [900, 700, ProductImageMasterSource::Imported],
            [900, 600, ProductImageMasterSource::Uploaded],
            null,
        );
        $this->givenImages(self::SECOND, null);

        $this->assertSame([
            [
                'product_id' => self::FIRST,
                'title' => 'First',
                'thumbnail_url' => 'https://cdn.example.test/990001.jpg',
                'lowest_tier' => 'poor',
                'master_width' => 900,
                'master_height' => 600,
                'images_needing_work' => 4,
            ],
            [
                'product_id' => self::SECOND,
                'title' => 'Second',
                'thumbnail_url' => 'https://cdn.example.test/990006.jpg',
                'lowest_tier' => null,
                'master_width' => null,
                'master_height' => null,
                'images_needing_work' => 1,
            ],
        ], $this->report()->json('data'));
    }

    #[Test]
    public function a_product_with_only_good_uploaded_images_is_not_listed(): void
    {
        $this->givenImages(self::FIRST, self::UPLOADED_GOOD);
        $this->givenImages(self::SECOND, [2400, 2400, ProductImageMasterSource::Imported]);

        $this->assertSame([self::SECOND], $this->productIds());
    }

    #[Test]
    public function a_long_thin_good_image_with_a_side_under_500_px_needs_work(): void
    {
        $this->givenImages(self::FIRST, [2400, 499, ProductImageMasterSource::Uploaded], [2400, 500, ProductImageMasterSource::Uploaded]);

        $report = $this->report();

        $this->assertSame([1], $report->json('data.*.images_needing_work'));
        $report->assertJsonPath('data.0.lowest_tier', 'good')->assertJsonPath('data.0.master_height', 499);
    }

    #[Test]
    public function an_image_that_was_removed_or_deleted_in_shopwired_does_not_count(): void
    {
        [, $removed] = $this->givenImages(self::FIRST, [600, 600, ProductImageMasterSource::Uploaded], [400, 400, ProductImageMasterSource::Uploaded]);
        DB::table('catalog.product_images')->where('id', $removed->value)->update(['removed_at' => '2026-12-23 10:00:00+00']);
        $this->givenImages(self::SECOND, [400, 400, ProductImageMasterSource::Imported]);
        DB::table('shopwired.products')->where('external_id', self::SECOND)->update(['images' => '[]']);

        $report = $this->report();

        $this->assertSame([self::FIRST], $report->json('data.*.product_id'));
        $this->assertSame(['images' => 1, 'images_with_uploaded_master' => 1, 'images_with_side_under_500' => 0], $report->json('progress'));
    }

    #[Test]
    public function a_page_past_the_last_keeps_the_total_and_the_progress_numbers(): void
    {
        foreach ([self::FIRST, self::SECOND, self::THIRD] as $product) {
            $this->givenImages($product, [600, 600, ProductImageMasterSource::Uploaded]);
        }

        $second = $this->report('?per_page=2&page=2');
        $third = $this->report('?per_page=2&page=3');

        $this->assertSame([self::THIRD], $second->json('data.*.product_id'));
        $second->assertJsonPath('meta.total', 3)->assertJsonPath('meta.last_page', 2);
        $this->assertSame([], $third->json('data'));
        $third->assertJsonPath('meta.total', 3)->assertJsonPath('progress.images', 3);
    }

    #[Test]
    public function a_request_without_a_login_answers_401(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }

    #[Test]
    #[TestWith(['standard', 200])]
    #[TestWith(['guest', 403])]
    public function the_report_is_open_to_staff_and_no_one_below(string $role, int $status): void
    {
        $this->asRole($role)->getJson(self::URL)->assertStatus($status);
    }

    /**
     * Puts the images in the synced product, in shop order.
     *
     * @param array{int, int, ProductImageMasterSource}|null ...$masters One per image: width, height and source. Null for an image without a master
     *
     * @return list<Uuid>
     */
    private function givenImages(int $productId, ?array ...$masters): array
    {
        $images = [];
        foreach (\array_keys($masters) as $position) {
            $id = $this->nextShopwiredImageId++;
            $images[] = new ProductImage($id, "https://cdn.example.test/{$id}.jpg", null, $position);
        }
        $listed = \array_map(static fn(ProductImage $image): array => $image->toArray(), $images);
        DB::table('shopwired.products')->where('external_id', $productId)->update(['images' => \json_encode($listed, \JSON_THROW_ON_ERROR)]);
        $this->app->make(ProductImageRepositoryInterface::class)->recordAssociated(IntId::from($productId), $images);

        $imageIds = [];
        foreach ($images as $position => $image) {
            $imageIds[] = $imageId = new Uuid(DB::table('catalog.product_images')
                ->where('product_external_id', $productId)
                ->where('shopwired_image_id', $image->id)
                ->value('id'));
            if ($masters[$position] !== null) {
                [$width, $height, $source] = $masters[$position];
                $this->addMaster($imageId, version: 1, width: $width, height: $height, source: $source);
            }
        }

        return $imageIds;
    }

    /**
     * @param array<int, int> $ranks Product ID => rank, 1 for the most popular
     */
    private function givenPopularityRanks(array $ranks): void
    {
        $scores = \array_fill_keys([
            'main_qty', 'main_turnover', 'recent_qty', 'recent_turnover', 'main_qty_rank', 'main_turnover_rank',
            'recent_qty_rank', 'recent_turnover_rank', 'main_score', 'recent_score', 'final_score', 'trend',
        ], 0);
        foreach ($ranks as $productId => $rank) {
            DB::table('catalog.product_popularity_snapshots')->insert([
                'snapshot_date' => self::SNAPSHOT_DATE,
                'algorithm_version' => 1,
                'parent_external_id' => $productId,
                'calculated_sort_order' => $rank,
                ...$scores,
            ]);
        }
    }

    /** @return list<int> */
    private function productIds(string $query = ''): array
    {
        return $this->report($query)->json('data.*.product_id');
    }

    /** @return TestResponse<JsonResponse> */
    private function report(string $query = ''): TestResponse
    {
        return $this->asRole('standard')->getJson(self::URL . $query)->assertOk();
    }
}
