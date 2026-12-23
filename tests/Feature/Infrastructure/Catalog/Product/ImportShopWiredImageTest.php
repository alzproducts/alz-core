<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Product;

use App\Application\Catalog\UseCases\CreateMasterUseCase;
use App\Application\Catalog\UseCases\ImportShopwiredImageUseCase;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\Listeners\UpdateShopwiredProductImageListener;
use App\Infrastructure\Catalog\Product\Repositories\EloquentProductImageImportRepository;
use App\Infrastructure\Jobs\Catalog\RecordImportedProductImageJob;
use App\Infrastructure\Jobs\Catalog\UpdateShopwiredProductImageJob;
use App\Infrastructure\Shopwired\Clients\ProductImageClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\AddsProductImageMasters;
use Tests\Support\Shopwired\FakeShopwiredProduct;
use Tests\Support\Storage\InMemoryS3Bucket;
use Tests\TestCase;

/**
 * One image's import, with each job of the chain run as soon as it is queued.
 */
#[CoversClass(CreateMasterUseCase::class)]
#[CoversClass(EloquentProductImageImportRepository::class)]
#[CoversClass(ImportShopwiredImageUseCase::class)]
#[CoversClass(ProductImageClient::class)]
#[CoversClass(RecordImportedProductImageJob::class)]
#[CoversClass(UpdateShopwiredProductImageListener::class)]
final class ImportShopWiredImageTest extends TestCase
{
    use AddsProductImageMasters;
    use DatabaseTransactions;

    private const int PRODUCT_ID = 2147462001;

    private const int SHOPWIRED_ID = 9801;

    private InMemoryS3Bucket $bucket;

    private FakeShopwiredProduct $shop;

    private Uuid $imageId;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->bucket = InMemoryS3Bucket::behindDisk('r2');
        $this->shop = FakeShopwiredProduct::install($this->bucket, self::PRODUCT_ID, self::SHOPWIRED_ID + 1);
        $this->imageId = $this->productImage(self::SHOPWIRED_ID, FakeShopwiredProduct::url(self::SHOPWIRED_ID));
    }

    #[Test]
    public function a_shop_image_becomes_an_imported_master_with_a_shop_copy_and_no_shopwired_api_call(): void
    {
        $photo = self::photo();
        $this->shop->holdFile(self::SHOPWIRED_ID, $photo);
        $jobs = [];
        Event::listen(JobProcessing::class, static function (JobProcessing $event) use (&$jobs): void {
            $jobs[] = $event->job->resolveName();
        });

        $this->import();

        $masters = $this->masters();
        $this->assertSame([[1, 'imported', 640, 480]], \array_map(static fn(object $master): array => [$master->version, $master->source, $master->width, $master->height], $masters));
        $copyKey = "products/{$this->imageId->value}/product.jpg";
        $this->assertSame([$masters[0]->storage_key, $copyKey], \array_keys($this->bucket->objects));
        $this->assertSame($photo, $this->bucket->objects[$masters[0]->storage_key]);
        $this->assertSame([$copyKey, 1, null, null, null], \array_values($this->record()));

        Http::assertSentCount(1);
        Http::assertSent(static fn(Request $request): bool => $request->url() === FakeShopwiredProduct::url(self::SHOPWIRED_ID) && $request->hasHeader('Accept', 'image/jpeg'));
        $this->assertNotContains(UpdateShopwiredProductImageJob::class, $jobs);
    }

    #[Test]
    public function an_import_that_finishes_after_a_staff_upload_adds_no_master(): void
    {
        $this->shop->holdFile(self::SHOPWIRED_ID, self::photo());
        $this->shop->onDownload = fn() => $this->addMaster($this->imageId, version: 1, width: 3000, height: 3000);

        $this->import();

        $this->assertSame(['uploaded'], \array_column($this->masters(), 'source'));
        $this->assertNull($this->record()['shop_copy_key']);
    }

    #[Test]
    public function a_failed_import_does_not_mark_a_staff_upload_made_meanwhile_as_failed(): void
    {
        $this->shop->onDownload = fn() => $this->addMaster($this->imageId, version: 1, width: 3000, height: 3000);

        $this->import();

        $this->assertSame([self::SHOPWIRED_ID], $this->shop->downloads);
        $this->assertNull($this->record()['upload_failure_reason']);
    }

    #[Test]
    public function an_image_with_a_master_is_not_downloaded(): void
    {
        $this->addMaster($this->imageId, version: 1, width: 3000, height: 3000);

        $this->import();

        $this->assertSame([], $this->shop->downloads);
    }

    #[Test]
    public function a_record_deleted_during_the_download_is_not_made_again(): void
    {
        $this->shop->holdFile(self::SHOPWIRED_ID, self::photo());
        $this->shop->onDownload = fn() => DB::table('catalog.product_images')->where('id', $this->imageId->value)->delete();

        $this->import();

        $this->assertFalse(DB::table('catalog.product_images')->where('id', $this->imageId->value)->exists());
        $this->assertSame([], $this->masters());
    }

    /**
     * @return iterable<string, array{string|null, int, string}>
     */
    public static function unusableFiles(): iterable
    {
        yield '404' => [null, 404, 'ShopWired has no file for this image.'];
        yield '403, as the image host answers for a missing file' => [null, 403, 'ShopWired has no file for this image.'];
        yield 'file that does not decode' => [\mb_strcut(self::photo(), 0, 6_000, '8bit'), 200, 'The image cannot be read.'];
        yield 'file of another type' => ['GIF89a', 200, 'The image is not a JPEG or PNG.'];
    }

    #[Test]
    #[DataProvider('unusableFiles')]
    public function an_image_that_cannot_be_imported_keeps_the_reason_and_gets_no_master(?string $contents, int $status, string $reason): void
    {
        $this->shop->noFileStatus = $status;
        if ($contents !== null) {
            $this->shop->holdFile(self::SHOPWIRED_ID, $contents);
        }

        $this->import();

        $this->assertSame($reason, $this->record()['upload_failure_reason']);
        $this->assertSame([], $this->masters());
        $this->assertSame([], $this->bucket->objects);
    }

    #[Test]
    public function an_image_whose_import_failed_loses_the_reason_once_it_is_imported(): void
    {
        $this->import();
        $this->assertNotNull($this->record()['upload_failure_reason']);

        $this->shop->holdFile(self::SHOPWIRED_ID, self::photo());
        $this->import();

        $this->assertNull($this->record()['upload_failure_reason']);
        $this->assertNull($this->record()['import_failed_at']);
        $this->assertCount(1, $this->masters());
    }

    #[Test]
    public function an_import_that_runs_out_of_attempts_saves_a_reason(): void
    {
        $this->shop->noFileStatus = 503;

        try {
            $this->import();
            $this->fail('The import finished.');
        } catch (ExternalServiceUnavailableException) {
            $this->assertSame('The import failed on every attempt.', $this->record()['upload_failure_reason']);
            $this->assertSame([], $this->masters());
        }
    }

    private function import(): void
    {
        RecordImportedProductImageJob::dispatchSync($this->imageId);
    }

    /** @return list<object> */
    private function masters(): array
    {
        return DB::table('catalog.product_image_masters')
            ->where('product_image_id', $this->imageId->value)
            ->orderBy('version')
            ->get(['version', 'source', 'storage_key', 'width', 'height'])
            ->all();
    }

    /** @return array<string, int|string|null> */
    private function record(): array
    {
        return (array) DB::table('catalog.product_images')
            ->where('id', $this->imageId->value)
            ->first(['shop_copy_key', 'shop_copy_master_version', 'live_master_version', 'upload_failure_reason', 'import_failed_at']);
    }

    private static function photo(): string
    {
        return (string) \file_get_contents(\dirname(__DIR__, 5) . '/tests/Fixtures/Images/photo-640x480.jpg');
    }
}
