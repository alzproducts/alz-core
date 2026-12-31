<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Product;

use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Application\Catalog\UseCases\RefreshStaleShopCopiesUseCase;
use App\Domain\Catalog\Product\ValueObjects\ImageOutputSettings;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\Dispatchers\QueuedCatalogSyncDispatcher;
use App\Infrastructure\Catalog\Repositories\StaleProductImageQueryRepository;
use App\Infrastructure\Jobs\Catalog\ReconcileStaleShopCopiesJob;
use App\Infrastructure\Jobs\Catalog\UpdateProductImageShopCopyJob;
use App\Infrastructure\Jobs\Catalog\UpdateShopwiredProductImageJob;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\AddsProductImageMasters;
use Tests\Feature\Concerns\SeedsShopwiredProductSkus;
use Tests\TestCase;

#[CoversClass(QueuedCatalogSyncDispatcher::class)]
#[CoversClass(ReconcileStaleShopCopiesJob::class)]
#[CoversClass(RefreshStaleShopCopiesUseCase::class)]
#[CoversClass(StaleProductImageQueryRepository::class)]
final class RefreshStaleShopCopiesTest extends TestCase
{
    use AddsProductImageMasters;
    use DatabaseTransactions;
    use SeedsShopwiredProductSkus;

    private const int PRODUCT_ID = 2147465001;

    private const int GONE_PRODUCT_ID = 2147465009;

    private int $nextShopwiredExternalId = self::PRODUCT_ID;

    private int $nextShopwiredImageId = 9700;

    private int $currentSettings;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->currentSettings = ImageOutputSettings::current()->version;
        $this->product('STALE-COPY', 'Stale copy product');
    }

    #[Test]
    public function an_uploaded_master_with_older_settings_is_made_again_and_an_imported_or_current_one_is_not(): void
    {
        $older = $this->liveImage(settings: $this->currentSettings - 1);
        $this->liveImage(settings: $this->currentSettings - 1, source: ProductImageMasterSource::Imported);
        $this->liveImage(settings: $this->currentSettings);

        $this->refresh();

        $this->assertSame([[$older], []], $this->queued());
    }

    #[Test]
    public function a_master_without_a_shop_copy_is_picked_up_after_an_hour_and_not_after_59_minutes(): void
    {
        $lost = $this->image();
        $this->master($lost, minutesAgo: 60);
        $this->master($this->image(), minutesAgo: 59);
        $this->master($this->image(), minutesAgo: 60, source: ProductImageMasterSource::Imported);

        $this->refresh();

        $this->assertSame([[$lost], []], $this->queued());
    }

    #[Test]
    public function a_shop_copy_that_is_not_live_is_uploaded_after_an_hour_and_not_after_59_minutes(): void
    {
        $lost = $this->image($this->shopCopy(minutesAgo: 60));
        $this->master($lost);
        $this->master($this->image($this->shopCopy(minutesAgo: 59)));

        $this->refresh();

        $this->assertSame([[], [[$lost, self::PRODUCT_ID]]], $this->queued());
    }

    #[Test]
    public function a_newer_master_whose_shop_copy_is_missing_gets_one(): void
    {
        $image = $this->liveImage();
        $this->master($image, version: 2);

        $this->refresh();

        $this->assertSame([[$image], []], $this->queued());
    }

    #[Test]
    public function an_image_that_failed_is_left_alone(): void
    {
        $this->master($this->image([...$this->shopCopy(settings: $this->currentSettings - 1), 'upload_failure_reason' => 'Refused']));

        $this->refresh();

        $this->assertSame([[], []], $this->queued());
    }

    #[Test]
    public function a_new_master_for_an_image_that_failed_is_picked_up(): void
    {
        $image = $this->image([...$this->shopCopy(), 'upload_failure_reason' => 'Refused']);
        $this->master($image);
        $this->addMaster(new Uuid($image), version: 2, width: 3000, height: 3000);
        DB::table('catalog.product_image_masters')->where('version', 2)->where('product_image_id', $image)->update(['created_at' => CarbonImmutable::now()->subHour()]);

        $this->refresh();

        $this->assertSame([[$image], []], $this->queued());
    }

    #[Test]
    public function an_image_that_left_the_shop_is_not_put_back(): void
    {
        $this->liveImage(settings: $this->currentSettings - 1, listed: false);
        $this->master($this->image([...$this->shopCopy(settings: $this->currentSettings - 1), 'product_external_id' => self::GONE_PRODUCT_ID]));

        $this->refresh();

        $this->assertSame([[], []], $this->queued());
    }

    #[Test]
    public function a_started_upload_of_a_remade_copy_is_finished_before_a_sync_lists_its_new_image(): void
    {
        $image = $this->image([...$this->shopCopy(), 'shopwired_image_id' => 9800, 'live_master_version' => 1, 'live_settings_version' => $this->currentSettings - 1]);
        $this->master($image);
        DB::table('catalog.product_image_uploads')->insert([
            'product_image_id' => $image,
            'master_version' => 1,
            'settings_version' => $this->currentSettings,
            'width' => 2048,
            'height' => 2048,
            'known_shopwired_image_ids' => '[]',
            'attempted_at' => CarbonImmutable::now()->subHours(2),
            'shopwired_image_id' => 9800,
        ]);

        $this->refresh();

        $this->assertSame([[], [[$image, self::PRODUCT_ID]]], $this->queued());
    }

    #[Test]
    public function a_second_run_adds_no_job_for_an_image_whose_job_is_still_waiting(): void
    {
        $older = $this->liveImage(settings: $this->currentSettings - 1);
        $notLive = $this->image($this->shopCopy());
        $this->master($notLive);

        $this->refresh();
        $this->travel(3)->hours();
        $this->refresh();

        $this->assertSame([[$older], [[$notLive, self::PRODUCT_ID]]], $this->queued());
    }

    #[Test]
    public function the_job_runs_hourly(): void
    {
        $event = \array_find(
            $this->app->make(Schedule::class)->events(),
            static fn(Event $event): bool => $event->description === 'reconcile-stale-shop-copies',
        );
        $this->assertInstanceOf(Event::class, $event);
        $this->assertSame('0 * * * *', $event->expression);

        $event->run($this->app);

        $this->assertCount(1, Queue::pushed(ReconcileStaleShopCopiesJob::class));
    }

    private function refresh(): void
    {
        $this->app->call([new ReconcileStaleShopCopiesJob(), 'handle']);
    }

    /** @return array{list<string>, list<array{string, int}>} Images to make a shop copy for, and images to upload with their product */
    private function queued(): array
    {
        return [
            Queue::pushed(UpdateProductImageShopCopyJob::class)->map(static fn(UpdateProductImageShopCopyJob $job): string => $job->imageId->value)->all(),
            Queue::pushed(UpdateShopwiredProductImageJob::class)->map(static fn(UpdateShopwiredProductImageJob $job): array => [$job->imageId->value, $job->productId->value])->all(),
        ];
    }

    /**
     * An image whose first master is in the shop.
     */
    private function liveImage(?int $settings = null, ProductImageMasterSource $source = ProductImageMasterSource::Uploaded, bool $listed = true): string
    {
        $settings ??= $this->currentSettings;
        $shopwiredId = $this->nextShopwiredImageId++;
        $image = $this->image([
            ...$this->shopCopy(settings: $settings),
            'shopwired_image_id' => $shopwiredId,
            'live_master_version' => 1,
            'live_settings_version' => $settings,
        ]);
        $this->master($image, source: $source);

        if ($listed) {
            DB::table('shopwired.products')->where('external_id', self::PRODUCT_ID)->update([
                'images' => DB::raw("images || '[{\"id\": {$shopwiredId}, \"url\": \"https://cdn.example.test/{$shopwiredId}.jpg\", \"sort_order\": 0}]'::jsonb"),
            ]);
        }

        return $image;
    }

    /** @param array<string, int|string|CarbonImmutable> $columns */
    private function image(array $columns = []): string
    {
        $id = Str::uuid7()->toString();
        DB::table('catalog.product_images')->insert(['id' => $id, 'product_external_id' => self::PRODUCT_ID, ...$columns, ...(isset($columns['shop_copy_width']) ? ['shop_copy_key' => "products/{$id}/product.jpg"] : [])]);

        return $id;
    }

    /** @return array<string, int|CarbonImmutable> The columns of a copy made from the first master */
    private function shopCopy(int $minutesAgo = 120, ?int $settings = null): array
    {
        return [
            'shop_copy_width' => 2048,
            'shop_copy_height' => 2048,
            'shop_copy_file_size' => 100_000,
            'shop_copy_settings_version' => $settings ?? $this->currentSettings,
            'shop_copy_master_version' => 1,
            'shop_copy_made_at' => CarbonImmutable::now()->subMinutes($minutesAgo),
        ];
    }

    private function master(string $image, int $minutesAgo = 120, int $version = 1, ProductImageMasterSource $source = ProductImageMasterSource::Uploaded): void
    {
        DB::table('catalog.product_image_masters')->insert([
            'product_image_id' => $image,
            'version' => $version,
            'storage_key' => "masters/{$image}/{$version}.jpg",
            'width' => 3000,
            'height' => 3000,
            'file_size' => 123_456,
            'format' => 'jpeg',
            'source' => $source->value,
            'created_at' => CarbonImmutable::now()->subMinutes($minutesAgo),
        ]);
    }
}
