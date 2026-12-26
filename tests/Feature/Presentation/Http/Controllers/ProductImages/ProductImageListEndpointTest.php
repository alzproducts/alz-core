<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Controllers\ProductImages;

use App\Application\Contracts\Catalog\ProductImageUploadRepositoryInterface;
use App\Domain\ValueObjects\Uuid;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Shopwired\FakeShopwiredProduct;

#[CoversNothing]
final class ProductImageListEndpointTest extends ProductImageEndpointTestCase
{
    #[Test]
    public function a_live_a_processing_and_a_failed_image_are_listed_with_every_field(): void
    {
        $live = $this->upload(self::jpeg(), 'Grab rail')->json('data.id');
        Queue::fake();
        $processing = $this->upload(self::otherJpeg())->json('data.id');
        $failed = $this->upload(self::jpeg())->json('data.id');
        $this->app->make(ProductImageUploadRepositoryInterface::class)->recordFailure(new Uuid($failed), 'Image is too small');

        $master = ['quality_tier' => 'poor', 'master_width' => 640, 'master_height' => 480, 'master_source' => 'uploaded'];
        $this->assertEqualsCanonicalizing([
            ['id' => $live, 'position' => 0, 'url' => FakeShopwiredProduct::url(self::NEW), 'alt_text' => 'Grab rail', ...$master, 'status' => 'live', 'failure_reason' => null],
            ['id' => $processing, 'position' => null, 'url' => null, 'alt_text' => null, ...$master, 'master_width' => 320, 'master_height' => 240, 'status' => 'processing', 'failure_reason' => null],
            ['id' => $failed, 'position' => null, 'url' => null, 'alt_text' => null, ...$master, 'status' => 'failed', 'failure_reason' => 'Image is too small'],
        ], $this->images()->assertOk()->json('data'));
    }

    #[Test]
    public function an_image_without_a_master_is_live_and_images_come_in_shop_order(): void
    {
        $this->givenShopImages(9402, 9401);

        $images = $this->images()->json('data');

        $this->assertSame([$this->imageId(9402), $this->imageId(9401)], \array_column($images, 'id'));
        $this->assertSame([
            'id' => $this->imageId(9402),
            'position' => 0,
            'url' => FakeShopwiredProduct::url(9402),
            'alt_text' => 'Alt text 9402',
            'quality_tier' => null,
            'master_width' => null,
            'master_height' => null,
            'master_source' => null,
            'status' => 'live',
            'failure_reason' => null,
        ], $images[0]);
    }

    #[Test]
    public function only_images_that_no_sync_has_listed_yet_stay_while_the_synced_list_is_behind(): void
    {
        $this->givenShopImages(9401, 9402);
        $deletedInShopwired = $this->imageId(9402);
        $replaced = $this->imageId(9401);
        $this->givenShopImages(9401);
        $this->replace($replaced, self::jpeg())->assertAccepted();
        $added = $this->upload(self::jpeg())->json('data.id');

        $this->assertSame([$replaced, $added], $this->images()->json('data.*.id'));

        $this->givenShopImages(self::NEW);
        $this->assertNotContains($deletedInShopwired, $this->images()->json('data.*.id'));
        $this->assertContains($added, $this->images()->json('data.*.id'));

        $this->givenShopImages(self::NEW, self::NEW + 1);
        $this->givenShopImages(self::NEW);
        $this->assertSame([$replaced], $this->images()->json('data.*.id'));
    }

    #[Test]
    public function an_image_that_was_deleted_in_shopwired_is_left_out(): void
    {
        $this->givenShopImages(9401, 9402);
        DB::table('shopwired.products')->where('external_id', self::PRODUCT_ID)->update(['images' => '[{"id": 9401, "url": "https://cdn.example.test/9401.jpg", "sort_order": 0}]']);

        $this->assertSame([$this->imageId(9401)], $this->images()->json('data.*.id'));
    }
}
