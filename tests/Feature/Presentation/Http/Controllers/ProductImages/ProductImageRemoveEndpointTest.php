<?php

declare(strict_types=1);

namespace Tests\Feature\Presentation\Http\Controllers\ProductImages;

use App\Application\Contracts\Catalog\ProductImageRepositoryInterface;
use App\Domain\Catalog\Product\Events\ProductVersionDerivedEvent;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Jobs\Catalog\CleanupRemovedProductImageJob;
use App\Infrastructure\Jobs\Catalog\ReconcileStaleShopCopiesJob;
use App\Infrastructure\Jobs\Catalog\UpdateProductImageShopCopyJob;
use App\Infrastructure\Jobs\Catalog\UpdateShopwiredProductImageJob;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\Shopwired\FakeShopwiredProduct;

#[CoversNothing]
final class ProductImageRemoveEndpointTest extends ProductImageEndpointTestCase
{
    private const int VARIATION = 71;

    private const string VARIATION_SKU = 'IMAGE-V71';

    #[Test]
    public function an_image_leaves_the_shop_and_its_masters_and_record_are_kept(): void
    {
        $this->givenShopImages(9401);
        $image = $this->upload(self::jpeg())->json('data.id');
        $this->shop->writes = [];

        $this->remove($image)->assertNoContent();

        $this->assertSame(['DELETE images/' . self::NEW], $this->shop->writes);
        $this->assertSame([9401 => 0], $this->shop->positions());
        $this->assertSame([[1, self::fixture('photo-640x480.jpg')]], $this->masters($image));
        $this->assertSame(self::NEW, DB::table('catalog.product_images')->where('id', $image)->whereNotNull('removed_at')->value('shopwired_image_id'));
        $this->assertSame([$this->imageId(9401)], $this->images()->json('data.*.id'));
        $this->remove($image)->assertNotFound();
    }

    #[Test]
    public function an_upload_job_that_runs_after_the_removal_adds_nothing(): void
    {
        $image = $this->uploadWithWaitingJobs();
        Queue::fakeFor(fn() => $this->app->call([new UpdateProductImageShopCopyJob(new Uuid($image)), 'handle']));

        $this->remove($image)->assertNoContent();
        \event(new ProductVersionDerivedEvent(new Uuid($image)));

        $this->assertSame([], $this->shop->writes);
    }

    #[Test]
    public function a_shop_copy_job_that_runs_after_the_removal_adds_nothing(): void
    {
        $image = $this->uploadWithWaitingJobs();
        $this->remove($image)->assertNoContent();

        UpdateProductImageShopCopyJob::dispatch(new Uuid($image));

        $this->assertSame([], $this->shop->writes);
    }

    #[Test]
    public function an_image_that_a_variation_uses_answers_409_with_the_variations_sku(): void
    {
        $this->givenShopImages(9401, 9402);
        $this->variationShows(2);

        $response = $this->remove($this->imageId(9402));

        $response->assertConflict()->assertJsonPath('error.errors.variation_skus', [self::VARIATION_SKU]);
        $this->assertSame([], $this->shop->writes);
        $this->assertCount(2, $this->images()->json('data'));
        $this->remove($this->imageId(9401))->assertNoContent();
    }

    #[Test]
    public function a_replaced_image_that_a_variation_uses_answers_409_before_the_next_sync(): void
    {
        $this->givenShopImages(9401, 9402);
        $this->variationShows(2);
        $this->shop->variations = [self::VARIATION => 2];
        $image = $this->imageId(9402);
        $this->replace($image, self::jpeg())->assertAccepted();
        $this->shop->writes = [];

        $this->remove($image)->assertConflict()->assertJsonPath('error.errors.variation_skus', ['UPLOAD-V71']);

        $this->assertSame([], $this->shop->writes);
    }

    #[Test]
    public function a_variation_keeps_its_picture_when_an_image_before_it_goes(): void
    {
        $this->givenShopImages(9401, 9402, 9403);
        $this->shop->variations = [self::VARIATION => 3];

        $this->remove($this->imageId(9401))->assertNoContent();

        $this->assertSame([self::VARIATION => 2], $this->shop->variations);
    }

    #[Test]
    public function an_image_that_a_variation_started_to_use_since_the_last_sync_is_put_back_with_the_reason(): void
    {
        $this->givenShopImages(9401, 9402);
        $this->shop->variations = [self::VARIATION => 2];

        $this->remove($this->imageId(9402))->assertNoContent();

        $this->assertSame([], $this->shop->writes);
        $kept = $this->images()->json('data.1');
        $this->assertSame([$this->imageId(9402), 'failed'], [$kept['id'], $kept['status']]);
        $this->assertStringContainsString('UPLOAD-V71', $kept['failure_reason']);
        $this->assertNull(DB::table('catalog.product_images')->where('id', $kept['id'])->value('upload_failure_reason'));
    }

    #[Test]
    public function an_image_that_shopwired_refuses_to_delete_is_put_back_with_the_reason_and_can_be_removed_again(): void
    {
        $this->givenShopImages(9401);
        $image = $this->imageId(9401);
        $this->shop->onWrite = static fn(): PromiseInterface => Http::response(['message' => 'Image is locked'], 422);
        $this->remove($image);

        $kept = $this->images()->json('data.0');
        $this->assertSame([$image, 'failed'], [$kept['id'], $kept['status']]);
        $this->assertStringContainsString('Image is locked', $kept['failure_reason']);

        $this->shop->onWrite = null;
        $this->remove($image)->assertNoContent();
        $this->assertSame([], $this->shop->images);
        $this->assertSame([], $this->images()->json('data'));
    }

    #[Test]
    #[TestWith([503])]
    #[TestWith([422])]
    public function a_removal_that_stopped_after_the_delete_still_relinks_the_variation_on_the_next_run(int $status): void
    {
        $this->givenShopImages(9401, 9402, 9403);
        $this->shop->variations = [self::VARIATION => 3];
        $image = $this->imageId(9401);
        $this->shop->onWrite = static fn(FakeShopwiredProduct $shop, string $call, Closure $carryOut): PromiseInterface => \str_starts_with($call, 'PUT variations') ? Http::response(null, $status) : $carryOut();
        $this->remove($image);
        $this->assertSame([self::VARIATION => 3], $this->shop->variations);
        $this->assertSame([$this->imageId(9402), $this->imageId(9403)], $this->images()->json('data.*.id'));

        $this->shop->onWrite = null;
        CleanupRemovedProductImageJob::dispatch(new Uuid($image), IntId::from(self::PRODUCT_ID));

        $this->assertSame([self::VARIATION => 2], $this->shop->variations);
        $this->assertSame(0, DB::table('catalog.product_image_removals')->where('product_image_id', $image)->count());
    }

    #[Test]
    public function a_removal_whose_job_was_lost_is_queued_again_after_an_hour(): void
    {
        $this->givenShopImages(9401);
        $image = $this->imageId(9401);
        Queue::fakeFor(fn() => $this->remove($image)->assertNoContent());
        Queue::fake();
        DB::table('catalog.product_image_removals')->where('product_image_id', $image)->update(['created_at' => \now()->subHours(2)]);

        $this->app->call([new ReconcileStaleShopCopiesJob(), 'handle']);

        $this->assertSame([], Queue::pushed(UpdateShopwiredProductImageJob::class)->all());
        $this->assertSame([$image], Queue::pushed(CleanupRemovedProductImageJob::class)->map(static fn(CleanupRemovedProductImageJob $job): string => $job->imageId->value)->all());
    }

    #[Test]
    public function a_sync_that_still_lists_the_image_does_not_bring_it_back(): void
    {
        $this->givenShopImages(9401);
        $this->remove($this->imageId(9401))->assertNoContent();

        $this->app->make(ProductImageRepositoryInterface::class)->recordAssociated(IntId::from(self::PRODUCT_ID), [
            new ProductImage(9401, FakeShopwiredProduct::url(9401), null, 0),
        ]);

        $this->assertSame([], $this->images()->json('data'));
    }

    private function uploadWithWaitingJobs(): string
    {
        return Queue::fakeFor(fn(): string => $this->upload(self::jpeg())->json('data.id'));
    }

    private function variationShows(int $imageIndex): void
    {
        DB::table('shopwired.product_variations')->insert([
            'product_id' => DB::table('shopwired.products')->where('external_id', self::PRODUCT_ID)->value('id'),
            'product_external_id' => self::PRODUCT_ID,
            'external_id' => self::VARIATION,
            'sku' => self::VARIATION_SKU,
            'price' => '50.00',
            'stock' => 0,
            'image_index' => $imageIndex,
            'options' => '[]',
            'created_at' => \now(),
            'updated_at' => \now(),
        ]);
    }
}
