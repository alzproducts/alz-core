<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Product;

use App\Application\Catalog\UseCases\CleanupOrphanedImagesUseCase;
use App\Application\Catalog\UseCases\DeleteOrphanedImageUseCase;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\Product\Repositories\InactiveProductRegister;
use App\Infrastructure\Catalog\Repositories\OrphanedProductImageRepository;
use App\Infrastructure\Jobs\Catalog\CleanupOrphanedImagesJob;
use App\Infrastructure\Jobs\Catalog\CleanupOrphanedProductImageJob;
use App\Infrastructure\Storage\R2ProductImageMasterStorage;
use App\Infrastructure\Storage\R2ProductImageShopCopyStorage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\AddsProductImageMasters;
use Tests\Support\Shopwired\FakeShopwiredProduct;
use Tests\Support\Storage\InMemoryS3Bucket;
use Tests\TestCase;

/**
 * The monthly run on the first of June 2030, for one image whose product was last synced with it on it two years before.
 */
#[CoversClass(CleanupOrphanedImagesUseCase::class)]
#[CoversClass(DeleteOrphanedImageUseCase::class)]
#[CoversClass(CleanupOrphanedImagesJob::class)]
#[CoversClass(CleanupOrphanedProductImageJob::class)]
#[CoversClass(InactiveProductRegister::class)]
#[CoversClass(OrphanedProductImageRepository::class)]
#[CoversClass(R2ProductImageMasterStorage::class)]
#[CoversClass(R2ProductImageShopCopyStorage::class)]
final class CleanupOrphanedImagesTest extends TestCase
{
    use AddsProductImageMasters;
    use DatabaseTransactions;

    private const int PRODUCT_ID = 2147462001;

    private const int IMAGE = 9831;

    private const string TWO_YEARS_BEFORE = '2028-06-01 03:00:00';

    private const string RUN = '2030-06-01 03:00:00';

    private const string CLEANUP_DATE = '2030-07-01 00:00:00';

    private FakeShopwiredProduct $shop;

    private InMemoryS3Bucket $bucket;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->bucket = InMemoryS3Bucket::behindDisk('r2');
        $this->shop = FakeShopwiredProduct::install($this->bucket, self::PRODUCT_ID, 9900);
        DB::table('catalog.product_images')->update(['pending_cleanup_at' => null]);
        DB::table('catalog.inactive_products')->delete();
    }

    #[Test]
    public function an_image_unlinked_for_two_years_on_a_product_inactive_for_two_years_gets_a_date_one_month_ahead(): void
    {
        $image = $this->imageLastLinkedAt(self::TWO_YEARS_BEFORE);
        $this->productInactiveFrom(self::TWO_YEARS_BEFORE);

        $this->runAt(self::RUN);

        $this->assertSame(self::CLEANUP_DATE, $this->cleanupDate($image));
    }

    #[Test]
    public function an_image_of_a_product_deleted_for_two_years_gets_a_date(): void
    {
        $image = $this->imageLastLinkedAt(self::TWO_YEARS_BEFORE);
        $this->at(self::TWO_YEARS_BEFORE);
        $this->app->make(ProductRepositoryInterface::class)->deleteByExternalId(IntId::from(self::PRODUCT_ID));

        $this->runAt(self::RUN);

        $this->assertSame(self::CLEANUP_DATE, $this->cleanupDate($image));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function oneDayShort(): iterable
    {
        yield 'unlinked' => ['2028-06-02 03:00:00', '2028-06-01 03:00:00', '2028-06-01 03:00:00'];
        yield 'inactive' => ['2028-06-01 03:00:00', '2028-06-02 03:00:00', '2028-06-01 03:00:00'];
        yield 'newest master, which the bucket lock still holds' => ['2028-06-01 03:00:00', '2028-06-01 03:00:00', '2028-06-02 03:00:00'];
    }

    #[Test]
    #[DataProvider('oneDayShort')]
    public function an_image_one_day_short_of_two_years_gets_no_date(string $unlinked, string $inactive, string $newestMaster): void
    {
        $image = $this->imageLastLinkedAt($unlinked);
        $this->productInactiveFrom($inactive);
        DB::table('catalog.product_image_masters')->where('product_image_id', $image->value)->update(['created_at' => self::london($newestMaster)]);

        $this->runAt(self::RUN);

        $this->assertNull($this->cleanupDate($image));
    }

    #[Test]
    public function a_product_that_was_active_in_between_starts_its_two_years_again(): void
    {
        $image = $this->imageLastLinkedAt('2027-01-01 09:00:00');
        $this->productInactiveFrom('2027-02-01 09:00:00');
        $this->syncAt('2029-01-01 09:00:00', isActive: true);
        $this->productInactiveFrom('2029-01-02 09:00:00');

        $this->runAt(self::RUN);

        $this->assertNull($this->cleanupDate($image));
    }

    #[Test]
    public function an_image_linked_again_loses_its_date_and_keeps_its_files(): void
    {
        $image = $this->orphanWithDate();
        $this->shop->images[self::IMAGE] = ['description' => '', 'sortOrder' => 0];
        $this->syncAt('2030-06-15 09:00:00', isActive: false);
        $files = $this->bucket->objects;

        $this->runAt(self::CLEANUP_DATE);

        $this->assertNull($this->cleanupDate($image));
        $this->assertSame($files, $this->bucket->objects);
    }

    #[Test]
    public function an_image_linked_again_after_its_deletion_was_queued_is_kept(): void
    {
        $image = $this->orphanWithDate();
        $this->shop->images[self::IMAGE] = ['description' => '', 'sortOrder' => 0];
        $this->syncAt(self::CLEANUP_DATE, isActive: false);
        $files = $this->bucket->objects;

        CleanupOrphanedProductImageJob::dispatchSync($image);

        $this->assertTrue($this->hasRecord($image));
        $this->assertSame($files, $this->bucket->objects);
    }

    #[Test]
    public function the_masters_the_shop_copy_and_the_record_go_once_the_date_has_come_and_not_the_day_before(): void
    {
        $image = $this->orphanWithDate();
        $files = $this->bucket->objects;

        $this->runAt('2030-06-30 03:00:00');
        $this->assertTrue($this->hasRecord($image));
        $this->assertSame($files, $this->bucket->objects);

        $this->runAt('2030-07-01 03:00:00');
        $this->assertFalse($this->hasRecord($image));
        $this->assertSame(0, DB::table('catalog.product_image_masters')->where('product_image_id', $image->value)->count());
        $this->assertSame(['masters/another-image/1.jpg'], \array_keys($this->bucket->objects));
    }

    #[Test]
    public function a_run_that_stopped_after_deleting_the_files_is_finished_by_the_next_one(): void
    {
        $image = $this->orphanWithDate();
        $this->bucket->objects = [];

        $this->runAt(self::CLEANUP_DATE);

        $this->assertFalse($this->hasRecord($image));
    }

    #[Test]
    #[DataProvider('refusedPrefixes')]
    public function a_refused_delete_leaves_the_record_and_logs_an_error(string $prefix): void
    {
        $image = $this->orphanWithDate();
        $this->bucket->refusesDeletes = true;
        $this->bucket->refusedPrefix = $prefix;
        $log = Log::spy();

        $this->at(self::CLEANUP_DATE);

        try {
            CleanupOrphanedProductImageJob::dispatchSync($image);
            $this->fail('The clean-up finished.');
        } catch (StorageOperationFailedException) {
            $this->assertTrue($this->hasRecord($image));
            $this->assertSame(1, DB::table('catalog.product_image_masters')->where('product_image_id', $image->value)->count());
            $log->shouldHaveReceived('error')->withArgs(static fn(string $message, array $context): bool => $message === 'Storage operation failed'
                && \str_starts_with($context['path'], $prefix . $image->value));
        }
    }

    /** @return iterable<string, array{string}> */
    public static function refusedPrefixes(): iterable
    {
        yield 'masters' => ['masters/'];
        yield 'shop copy' => ['products/'];
    }

    /** An image with two master files, one of them never recorded, that got its clean-up date in the run of June 2030. */
    private function orphanWithDate(): Uuid
    {
        $image = $this->imageLastLinkedAt(self::TWO_YEARS_BEFORE);
        $this->productInactiveFrom(self::TWO_YEARS_BEFORE);
        $this->bucket->objects = [
            "masters/{$image->value}/1.jpg" => 'master',
            "masters/{$image->value}/unrecorded.jpg" => 'master of an interrupted upload',
            "products/{$image->value}/product.jpg" => 'shop copy',
            'masters/another-image/1.jpg' => 'master of another image',
        ];
        $this->runAt(self::RUN);

        return $image;
    }

    private function imageLastLinkedAt(string $time): Uuid
    {
        $this->at($time);
        $this->shop->addDirectly(self::IMAGE);
        $image = new Uuid(DB::table('catalog.product_images')->where('shopwired_image_id', self::IMAGE)->value('id'));
        $this->addMaster($image, version: 1, width: 3000, height: 3000);
        DB::table('catalog.product_image_masters')->where('product_image_id', $image->value)->update(['created_at' => self::london($time)]);

        unset($this->shop->images[self::IMAGE]);
        $this->shop->syncProduct();

        return $image;
    }

    /** Syncs the inactive product again a month later, which must not move the date. */
    private function productInactiveFrom(string $time): void
    {
        $this->syncAt($time, isActive: false);
        $this->syncAt(CarbonImmutable::parse($time)->addMonth()->toDateTimeString(), isActive: false);
    }

    private function syncAt(string $time, bool $isActive): void
    {
        $this->at($time);
        $this->shop->isActive = $isActive;
        $this->shop->syncProduct();
    }

    private function runAt(string $time): void
    {
        $this->at($time);
        CleanupOrphanedImagesJob::dispatchSync();
    }

    private function at(string $time): void
    {
        $this->travelTo(self::london($time));
    }

    private static function london(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($time, 'Europe/London')->utc();
    }

    private function cleanupDate(Uuid $image): ?string
    {
        $date = DB::table('catalog.product_images')->where('id', $image->value)->value('pending_cleanup_at');

        return $date === null ? null : CarbonImmutable::parse($date)->setTimezone('Europe/London')->toDateTimeString();
    }

    private function hasRecord(Uuid $image): bool
    {
        return DB::table('catalog.product_images')->where('id', $image->value)->exists();
    }
}
