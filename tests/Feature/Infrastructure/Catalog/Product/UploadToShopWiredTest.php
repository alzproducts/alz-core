<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Product;

use App\Application\Catalog\Commands\AddProductImageMasterCommand;
use App\Application\Catalog\Commands\RecordProductImageShopCopyCommand;
use App\Application\Catalog\Enums\ProductImageMasterFormat;
use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Application\Catalog\Services\ProductImageUploadFinisherService;
use App\Application\Catalog\Services\ProductImageUploadSenderService;
use App\Application\Catalog\UseCases\UploadToShopwiredUseCase;
use App\Application\Contracts\Catalog\ProductImageRepositoryInterface;
use App\Application\Contracts\Catalog\ProductImageShopCopyStorageInterface;
use App\Application\Contracts\Shopwired\ProductImageClientInterface;
use App\Domain\Catalog\Product\Events\ImageUploadedToShopwiredEvent;
use App\Domain\Catalog\Product\Events\ProductVersionDerivedEvent;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Catalog\Product\ValueObjects\ProductImageLayout;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\TransientApiFailure;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\Listeners\UpdateShopwiredProductImageListener;
use App\Infrastructure\Catalog\Product\Repositories\EloquentProductImageUploadRepository;
use App\Infrastructure\Catalog\Product\Repositories\RetiredProductImageRegister;
use App\Infrastructure\Jobs\Catalog\UpdateShopwiredProductImageJob;
use App\Infrastructure\Shopwired\Clients\ProductImageClient;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Jcupitt\Vips\Image;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Shopwired\FakeShopwiredProduct;
use Tests\Support\Storage\InMemoryS3Bucket;
use Tests\TestCase;

#[CoversClass(EloquentProductImageUploadRepository::class)]
#[CoversClass(ProductImageClient::class)]
#[CoversClass(ProductImageLayout::class)]
#[CoversClass(ProductImageUploadFinisherService::class)]
#[CoversClass(ProductImageUploadSenderService::class)]
#[CoversClass(RetiredProductImageRegister::class)]
#[CoversClass(UpdateShopwiredProductImageJob::class)]
#[CoversClass(UpdateShopwiredProductImageListener::class)]
#[CoversClass(UploadToShopwiredUseCase::class)]
final class UploadToShopWiredTest extends TestCase
{
    use DatabaseTransactions;

    private const int PRODUCT_ID = 2147463001;

    private const int VARIATION = 71;

    /** The ID ShopWired gives the first image a test adds. */
    private const int NEW = 9500;

    private const int COPY_WIDTH = 120;

    private const int COPY_HEIGHT = 80;

    private FakeShopwiredProduct $shop;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([ImageUploadedToShopwiredEvent::class]);
        Sleep::fake();
        $this->shop = FakeShopwiredProduct::install(InMemoryS3Bucket::behindDisk('r2'), self::PRODUCT_ID, self::NEW);
    }

    #[Test]
    public function a_new_image_goes_to_the_end_and_its_shopwired_id_and_url_are_recorded(): void
    {
        $this->givenShopImages([9401 => 0, 9402 => 1]);
        $image = $this->imageWithCopy();

        $this->derived($image);

        $this->assertSame([9401 => 0, 9402 => 1, self::NEW => 2], $this->shop->positions());
        $this->assertSame([self::NEW, FakeShopwiredProduct::url(self::NEW), 2], $this->shopwiredFields($image));
        $this->assertSame([1, 1, null], $this->uploadStatus($image));
        $this->assertSame(['POST images'], $this->shop->writes);
        Event::assertDispatchedOnce(ImageUploadedToShopwiredEvent::class);
        Event::assertDispatched(ImageUploadedToShopwiredEvent::class, static fn(ImageUploadedToShopwiredEvent $event): bool => $event->imageId->equals($image));
    }

    #[Test]
    public function a_replaced_second_image_of_four_ends_second_and_the_rest_stay_as_they_were(): void
    {
        $this->givenFourShopImages();
        $image = $this->imageWithCopy(replaces: 9402);

        $this->derived($image);

        $this->assertSame([9401 => 0, self::NEW => 1, 9403 => 2, 9404 => 3], $this->shop->positions());
        $this->assertSame('Alt text 9402', $this->shop->images[self::NEW]['description']);
        $this->assertSame([self::NEW, FakeShopwiredProduct::url(self::NEW), 1], $this->shopwiredFields($image));
        $this->assertSame(['POST images', 'DELETE images/9402', 'PUT images/' . self::NEW], $this->shop->writes);
    }

    #[Test]
    public function images_that_shopwired_renumbers_after_the_delete_go_back_to_their_positions(): void
    {
        $this->givenFourShopImages();
        $image = $this->imageWithCopy(replaces: 9402);
        $this->afterDelete(static function (FakeShopwiredProduct $shop): void {
            foreach (\array_keys($shop->images) as $position => $id) {
                $shop->images[$id]['sortOrder'] = $position;
            }
        });

        $this->derived($image);

        $this->assertSame([9401 => 0, self::NEW => 1, 9403 => 2, 9404 => 3], $this->shop->positions());
        $this->assertSame('Alt text 9403', $this->shop->images[9403]['description']);
    }

    #[Test]
    public function a_variation_whose_image_changed_is_set_back_to_the_replaced_pictures_position(): void
    {
        $this->givenFourShopImages();
        $this->shop->variations = [self::VARIATION => 2, 72 => 4, 73 => null];
        $image = $this->imageWithCopy(replaces: 9402);
        $this->afterDelete(static function (FakeShopwiredProduct $shop): void {
            $shop->variations = [self::VARIATION => 1, 72 => 3, 73 => null];
        });

        $this->derived($image);

        $this->assertSame([self::VARIATION => 2, 72 => 4, 73 => null], $this->shop->variations);
    }

    #[Test]
    public function a_variation_keeps_its_picture_while_shopwired_still_lists_the_deleted_image(): void
    {
        $this->givenFourShopImages();
        $this->shop->variations = [self::VARIATION => 3];
        $this->shop->listsDeletedImages = true;
        $image = $this->imageWithCopy(replaces: 9402);

        $this->derived($image);

        $this->assertSame([self::VARIATION => 3], $this->shop->variations);
        $this->assertSame(['POST images', 'DELETE images/9402', 'PUT images/' . self::NEW], $this->shop->writes);
    }

    #[Test]
    public function a_job_that_failed_after_the_add_call_finishes_on_retry_with_one_new_image(): void
    {
        $this->givenFourShopImages();
        $this->shop->variations = [self::VARIATION => 2];
        $image = $this->imageWithCopy(replaces: 9402);
        $this->shop->onWrite = static fn(FakeShopwiredProduct $shop, string $call, Closure $carryOut): PromiseInterface => $call === 'DELETE images/9402'
            ? Http::response(null, 503)
            : $carryOut();
        $this->assertStopped($image);
        $this->assertSame([9401 => 0, 9402 => 1, 9403 => 2, 9404 => 3, self::NEW => 4], $this->shop->positions());
        $this->assertSame([null, null, null], $this->uploadStatus($image));

        $this->shop->onWrite = null;
        $this->derived($image);

        $this->assertSame([9401 => 0, self::NEW => 1, 9403 => 2, 9404 => 3], $this->shop->positions());
        $this->assertSame([self::VARIATION => 2], $this->shop->variations);
        $this->assertSame(1, $this->shop->addedImages());
        $this->assertSame([1, 1, null], $this->uploadStatus($image));
    }

    #[Test]
    public function a_retry_uses_the_image_of_an_add_call_whose_new_id_was_never_saved(): void
    {
        $this->givenFourShopImages();
        $image = $this->imageWithCopy(replaces: 9402);
        $this->loseTheAnswerToTheNextAdd();
        $this->assertStopped($image);
        $this->assertSame(9402, $this->shopwiredFields($image)[0]);

        $this->minutePasses();
        $this->derived($image);

        $this->assertSame(1, $this->shop->addedImages());
        $this->assertSame([9401 => 0, self::NEW => 1, 9403 => 2, 9404 => 3], $this->shop->positions());
        $this->assertSame([self::NEW, FakeShopwiredProduct::url(self::NEW), 1], $this->shopwiredFields($image));
    }

    #[Test]
    public function a_retry_within_a_minute_of_the_lost_add_call_waits(): void
    {
        $image = $this->imageWithCopy();
        $this->loseTheAnswerToTheNextAdd();
        $this->assertStopped($image);
        $reads = $this->shop->reads;

        $this->derived($image);

        $this->assertSame(1, $this->shop->addedImages());
        $this->assertSame($reads, $this->shop->reads);
        $this->assertNull($this->shopwiredFields($image)[0]);
    }

    #[Test]
    public function a_retry_adds_the_image_when_the_only_new_one_has_another_size_or_owner(): void
    {
        $first = $this->imageWithCopy();
        $this->shop->onWrite = static fn(): PromiseInterface => Http::response(null, 503);
        $this->assertStopped($first);
        $this->shop->onWrite = null;
        $this->derived($this->imageWithCopy());
        $this->derived($this->imageWithCopy(width: 60, height: 60));

        $this->minutePasses();
        $this->derived($first);

        $this->assertSame([self::NEW => 0, self::NEW + 1 => 1, self::NEW + 2 => 2], $this->shop->positions());
        $this->assertSame(self::NEW + 2, $this->shopwiredFields($first)[0]);
    }

    #[Test]
    public function a_copy_made_after_the_lost_add_call_replaces_the_image_that_call_added(): void
    {
        $image = $this->imageWithCopy();
        $this->loseTheAnswerToTheNextAdd();
        $this->assertStopped($image);
        $this->giveCopy($image, version: 2, width: 60, height: 60);

        $this->minutePasses();
        $this->derived($image);

        $this->assertSame([self::NEW + 1 => 0], $this->shop->positions());
        $this->assertSame([2, 1, null], $this->uploadStatus($image));
    }

    #[Test]
    public function another_images_upload_that_stopped_halfway_is_finished_first(): void
    {
        $this->givenFourShopImages();
        $this->shop->variations = [self::VARIATION => 2, 73 => 3];
        $stopped = $this->imageWithCopy(replaces: 9402);
        $next = $this->imageWithCopy(replaces: 9403);
        $this->shop->onWrite = static fn(FakeShopwiredProduct $shop, string $call, Closure $carryOut): PromiseInterface => \str_starts_with($call, 'PUT') ? Http::response(null, 503) : $carryOut();
        $this->assertStopped($stopped);

        $this->shop->onWrite = null;
        $this->derived($next);

        $this->assertSame([9401 => 0, self::NEW => 1, self::NEW + 1 => 2, 9404 => 3], $this->shop->positions());
        $this->assertSame([self::VARIATION => 2, 73 => 3], $this->shop->variations);
        $this->assertSame([1, 1, null], $this->uploadStatus($stopped));
    }

    #[Test]
    public function an_upload_whose_new_image_staff_deleted_is_marked_failed_and_the_next_copy_is_added_afresh(): void
    {
        $this->givenFourShopImages();
        $stopped = $this->imageWithCopy(replaces: 9402);
        $this->stopBeforePlacing($stopped);
        unset($this->shop->images[self::NEW]);

        $this->derived($this->imageWithCopy(replaces: 9403));

        $this->assertSame([9401 => 0, self::NEW + 1 => 2, 9404 => 3], $this->shop->positions());
        $this->assertSame([null, null, 'The uploaded image is no longer in ShopWired'], $this->uploadStatus($stopped));

        $this->giveCopy($stopped, version: 2);
        $this->derived($stopped);

        $this->assertSame([9401 => 0, self::NEW + 1 => 2, 9404 => 3, self::NEW + 2 => 4], $this->shop->positions());
        $this->assertSame([2, 1, null], $this->uploadStatus($stopped));
    }

    #[Test]
    public function a_refusal_of_another_images_stopped_upload_does_not_stop_this_one(): void
    {
        $this->givenFourShopImages();
        $stopped = $this->imageWithCopy(replaces: 9402);
        $next = $this->imageWithCopy(replaces: 9403);
        $this->stopBeforePlacing($stopped);
        $this->shop->onWrite = static fn(FakeShopwiredProduct $shop, string $call, Closure $carryOut): PromiseInterface => $call === 'PUT images/' . self::NEW ? Http::response(['message' => 'Refused'], 422) : $carryOut();

        $this->derived($next);

        $this->assertSame([null, null, 'Refused'], $this->uploadStatus($stopped));
        $this->assertSame([1, 1, null], $this->uploadStatus($next));
        $this->assertSame(self::NEW + 1, $this->shopwiredFields($next)[0]);
    }

    #[Test]
    public function a_variation_keeps_its_picture_when_staff_put_an_image_first_before_the_retry(): void
    {
        $this->givenShopImages([9401 => 1, 9402 => 2, 9403 => 3]);
        $this->shop->variations = [self::VARIATION => 3];
        $image = $this->imageWithCopy(replaces: 9402);
        $this->stopBeforePlacing($image);
        $this->shop->images = [9900 => ['description' => 'By staff', 'sortOrder' => 0]] + $this->shop->images;

        $this->derived($image);

        $this->assertSame([9900 => 0, 9401 => 1, self::NEW => 2, 9403 => 3], $this->shop->positions());
        $this->assertSame([self::VARIATION => 4], $this->shop->variations);
    }

    #[Test]
    public function a_variation_is_left_alone_until_shopwired_lists_the_new_image(): void
    {
        $this->givenFourShopImages();
        $this->shop->variations = [self::VARIATION => 4];
        $image = $this->imageWithCopy(replaces: 9402);
        $this->shop->unlistedImageId = self::NEW;

        $this->derived($image);

        $this->assertSame([self::VARIATION => 4], $this->shop->variations);
        $this->assertSame([null, null, null], $this->uploadStatus($image));

        $this->shop->unlistedImageId = null;
        $this->derived($image);

        $this->assertSame([self::VARIATION => 4], $this->shop->variations);
        $this->assertSame([1, 1, null], $this->uploadStatus($image));
    }

    #[Test]
    public function a_replaced_image_keeps_its_place_when_all_images_share_one_position(): void
    {
        $this->givenShopImages([9401 => 0, 9402 => 0, 9403 => 0]);
        $this->shop->variations = [self::VARIATION => 3];

        $this->derived($this->imageWithCopy(replaces: 9402));

        $this->assertSame([9401 => 0, self::NEW => 1, 9403 => 2], $this->shop->positions());
        $this->assertSame([self::VARIATION => 3], $this->shop->variations);
    }

    #[Test]
    public function an_image_that_another_images_later_add_call_made_is_left_to_that_one(): void
    {
        $first = $this->imageWithCopy();
        $second = $this->imageWithCopy();
        $this->shop->onWrite = static fn(): PromiseInterface => Http::response(null, 503);
        $this->assertStopped($first);
        $this->minutePasses();
        $this->loseTheAnswerToTheNextAdd();
        $this->assertStopped($second);
        $this->minutePasses();

        $this->derived($first);
        $this->derived($second);

        $this->assertSame(self::NEW + 1, $this->shopwiredFields($first)[0]);
        $this->assertSame(self::NEW, $this->shopwiredFields($second)[0]);
        $this->assertCount(2, $this->shop->images);
    }

    #[Test]
    public function the_new_id_moves_to_the_original_record_when_the_webhook_came_first(): void
    {
        $this->givenFourShopImages();
        $image = $this->imageWithCopy(replaces: 9402);
        $this->shop->onWrite = function (FakeShopwiredProduct $shop, string $call, Closure $carryOut): PromiseInterface {
            $answer = $carryOut();
            if ($call === 'POST images') {
                $this->sync(self::NEW);
                $this->addMaster($this->recordOf(self::NEW), 1, ProductImageMasterSource::Imported);
            }

            return $answer;
        };

        $this->derived($image);

        $this->assertTrue($this->recordOf(self::NEW)->equals($image));
        $this->assertSame(1, DB::table('catalog.product_images')->where('product_external_id', self::PRODUCT_ID)->where('shopwired_image_id', self::NEW)->count());
        $this->assertSame(4, DB::table('catalog.product_images')->where('product_external_id', self::PRODUCT_ID)->count());
    }

    #[Test]
    public function a_second_event_for_a_copy_that_is_live_makes_no_shopwired_call(): void
    {
        $image = $this->imageWithCopy();
        $this->derived($image);
        $this->assertCount(1, $this->shop->reads);

        $this->derived($image);

        $this->assertCount(1, $this->shop->reads);
        $this->assertSame(['POST images'], $this->shop->writes);
    }

    #[Test]
    public function a_404_on_the_delete_call_counts_as_deleted(): void
    {
        $this->givenFourShopImages();
        $image = $this->imageWithCopy(replaces: 9402);
        $this->shop->onWrite = static function (FakeShopwiredProduct $shop, string $call, Closure $carryOut): PromiseInterface {
            $answer = $carryOut();

            return $call === 'DELETE images/9402' ? Http::response(['message' => 'Not found'], 404) : $answer;
        };

        $this->derived($image);

        $this->assertContains('DELETE images/9402', $this->shop->writes);
        $this->assertSame([1, 1, null], $this->uploadStatus($image));
        $this->assertSame([9401 => 0, self::NEW => 1, 9403 => 2, 9404 => 3], $this->shop->positions());
    }

    #[Test]
    public function a_refused_upload_leaves_the_old_image_live_and_saves_the_reason(): void
    {
        $this->givenFourShopImages();
        $image = $this->imageWithCopy(replaces: 9402);
        $this->shop->onWrite = static fn(): PromiseInterface => Http::response(['message' => 'Image could not be read'], 422);

        $this->derived($image);

        $this->assertSame([9401 => 0, 9402 => 1, 9403 => 2, 9404 => 3], $this->shop->positions());
        $this->assertSame(9402, $this->shopwiredFields($image)[0]);
        $this->assertSame([null, null, 'Image could not be read'], $this->uploadStatus($image));
        Event::assertNotDispatched(ImageUploadedToShopwiredEvent::class);

        $this->shop->onWrite = null;
        $this->giveCopy($image, version: 2);
        $this->assertSame([null, null, null], $this->uploadStatus($image));
        $this->derived($image);

        $this->assertSame([2, 1, null], $this->uploadStatus($image));
    }

    #[Test]
    public function an_image_file_on_another_host_is_never_requested(): void
    {
        try {
            $this->app->make(ProductImageClientInterface::class)->download(new ProductImage(1, 'https://cdn.ecommercedns.uk.example.test/1.jpg', null, 0));
            $this->fail('The download was not refused.');
        } catch (InvalidApiResponseException) {
            Http::assertNothingSent();
        }
    }

    #[Test]
    public function an_imported_master_makes_no_shopwired_request(): void
    {
        $this->givenFourShopImages();
        $imported = $this->imageWithCopy(replaces: 9402, source: ProductImageMasterSource::Imported);

        $this->derived($imported);

        Http::assertNothingSent();

        $this->derived($this->imageWithCopy(replaces: 9403));

        $this->assertSame(1, $this->shop->addedImages());
    }

    #[Test]
    public function an_upload_waits_on_the_default_queue_while_another_image_of_the_product_uploads(): void
    {
        $image = $this->imageWithCopy();
        $job = new UpdateShopwiredProductImageJob($image, IntId::from(self::PRODUCT_ID));
        $this->assertSame('default', $job->queue);
        $lock = Cache::lock(new WithoutOverlapping((string) self::PRODUCT_ID)->getLockKey($job), 60);
        $lock->get();

        $this->derived($image);
        $this->assertSame([], $this->shop->writes);

        $lock->release();
        UpdateShopwiredProductImageJob::dispatchSync($image, IntId::from(self::PRODUCT_ID));
        $this->assertSame(['POST images'], $this->shop->writes);
    }

    /** @param array<int, int> $positions image ID => position */
    private function givenShopImages(array $positions): void
    {
        foreach ($positions as $id => $position) {
            $this->shop->images[$id] = ['description' => "Alt text {$id}", 'sortOrder' => $position];
        }

        $this->sync(...\array_keys($positions));
    }

    private function givenFourShopImages(): void
    {
        $this->givenShopImages([9401 => 0, 9402 => 1, 9403 => 2, 9404 => 3]);
    }

    private function sync(int ...$shopwiredImageIds): void
    {
        $this->app->make(ProductImageRepositoryInterface::class)->recordAssociated(IntId::from(self::PRODUCT_ID), \array_map(
            fn(int $id): ProductImage => new ProductImage($id, FakeShopwiredProduct::url($id), null, $this->shop->images[$id]['sortOrder']),
            \array_values($shopwiredImageIds),
        ));
    }

    /**
     * An image whose shop copy is waiting for ShopWired.
     */
    private function imageWithCopy(
        ?int $replaces = null,
        ProductImageMasterSource $source = ProductImageMasterSource::Uploaded,
        int $width = self::COPY_WIDTH,
        int $height = self::COPY_HEIGHT,
    ): Uuid {
        $image = $replaces === null ? new Uuid(Str::uuid7()->toString()) : $this->recordOf($replaces);
        $this->app->make(ProductImageRepositoryInterface::class)->lockOrCreate($image, IntId::from(self::PRODUCT_ID));
        $this->giveCopy($image, 1, $width, $height, $source);

        return $image;
    }

    private function giveCopy(
        Uuid $image,
        int $version,
        int $width = self::COPY_WIDTH,
        int $height = self::COPY_HEIGHT,
        ProductImageMasterSource $source = ProductImageMasterSource::Uploaded,
    ): void {
        $contents = Image::black($width, $height)->jpegsave_buffer();
        $this->addMaster($image, $version, $source);

        $this->app->make(ProductImageRepositoryInterface::class)->recordShopCopy(new RecordProductImageShopCopyCommand(
            imageId: $image,
            storageKey: $this->app->make(ProductImageShopCopyStorageInterface::class)->store($image, $contents),
            width: $width,
            height: $height,
            fileSize: \mb_strlen($contents, '8bit'),
            settingsVersion: 1,
            masterVersion: $version,
        ));
    }

    private function addMaster(Uuid $image, int $version, ProductImageMasterSource $source): void
    {
        $id = Str::uuid7()->toString();

        $this->app->make(ProductImageRepositoryInterface::class)->addMaster(new AddProductImageMasterCommand(
            id: new Uuid($id),
            imageId: $image,
            version: $version,
            storageKey: "masters/{$image->value}/{$id}.jpg",
            width: 3000,
            height: 2000,
            fileSize: 123_456,
            format: ProductImageMasterFormat::Jpeg,
            source: $source,
        ));
    }

    /**
     * Queues the job, which runs at once.
     */
    private function derived(Uuid $image): void
    {
        \event(new ProductVersionDerivedEvent($image));
    }

    private function assertStopped(Uuid $image): void
    {
        try {
            $this->derived($image);
        } catch (TransientApiFailure) {
            return;
        }

        $this->fail('The job was not stopped.');
    }

    /**
     * Stops the upload once the old image is gone and the new one is still last.
     */
    private function stopBeforePlacing(Uuid $image): void
    {
        $this->shop->onWrite = static fn(FakeShopwiredProduct $shop, string $call, Closure $carryOut): PromiseInterface => \str_starts_with($call, 'PUT') ? Http::response(null, 503) : $carryOut();
        $this->assertStopped($image);
        $this->shop->onWrite = null;
    }

    /** @param Closure(FakeShopwiredProduct): void $change */
    private function afterDelete(Closure $change): void
    {
        $this->shop->onWrite = static function (FakeShopwiredProduct $shop, string $call, Closure $carryOut) use ($change): PromiseInterface {
            $answer = $carryOut();
            if (\str_starts_with($call, 'DELETE')) {
                $change($shop);
            }

            return $answer;
        };
    }

    private function loseTheAnswerToTheNextAdd(): void
    {
        $this->shop->onWrite = static function (FakeShopwiredProduct $shop, string $call, Closure $carryOut): PromiseInterface {
            $shop->onWrite = null;

            return FakeShopwiredProduct::loseAnswer($carryOut);
        };
    }

    private function minutePasses(): void
    {
        DB::table('catalog.product_image_uploads')->update(['attempted_at' => DB::raw("attempted_at - interval '61 seconds'")]);
    }

    private function recordOf(int $shopwiredImageId): Uuid
    {
        return new Uuid(DB::table('catalog.product_images')
            ->where('product_external_id', self::PRODUCT_ID)
            ->where('shopwired_image_id', $shopwiredImageId)
            ->value('id'));
    }

    /** @return list<int|string|null> ShopWired ID, URL and position */
    private function shopwiredFields(Uuid $image): array
    {
        return \array_values((array) DB::table('catalog.product_images')->where('id', $image->value)->first(['shopwired_image_id', 'shopwired_url', 'position']));
    }

    /** @return list<int|string|null> Live master version, live settings version and failure reason */
    private function uploadStatus(Uuid $image): array
    {
        return \array_values((array) DB::table('catalog.product_images')->where('id', $image->value)->first(['live_master_version', 'live_settings_version', 'upload_failure_reason']));
    }
}
