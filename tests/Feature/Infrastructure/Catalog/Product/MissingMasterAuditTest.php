<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Product;

use App\Application\Catalog\UseCases\ImportMissingMastersUseCase;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\Product\Repositories\EloquentProductImageImportRepository;
use App\Infrastructure\Jobs\Catalog\ReconcileMissingMastersJob;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\AddsProductImageMasters;
use Tests\Support\Shopwired\FakeShopwiredProduct;
use Tests\Support\Storage\InMemoryS3Bucket;
use Tests\TestCase;

#[CoversClass(ReconcileMissingMastersJob::class)]
#[CoversClass(ImportMissingMastersUseCase::class)]
#[CoversClass(EloquentProductImageImportRepository::class)]
final class MissingMasterAuditTest extends TestCase
{
    use AddsProductImageMasters;
    use DatabaseTransactions;

    private const int PRODUCT_ID = 2147462001;

    private const int IMAGE = 9811;

    private FakeShopwiredProduct $shop;

    private InMemoryS3Bucket $bucket;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->bucket = InMemoryS3Bucket::behindDisk('r2');
        $this->shop = FakeShopwiredProduct::install($this->bucket, self::PRODUCT_ID, 9900);
        DB::table('catalog.product_images')->whereNotNull('shopwired_image_id')->update(['shopwired_image_id' => null]);
    }

    #[Test]
    public function an_image_that_a_product_sync_brought_in_is_imported_by_the_next_run(): void
    {
        $photo = (string) \file_get_contents(\dirname(__DIR__, 5) . '/tests/Fixtures/Images/photo-640x480.jpg');
        $this->shop->holdFile(self::IMAGE, $photo);
        $this->shop->addDirectly(self::IMAGE);

        $this->audit();

        $masters = DB::table('catalog.product_image_masters AS m')
            ->join('catalog.product_images AS i', 'i.id', '=', 'm.product_image_id')
            ->where('i.shopwired_image_id', self::IMAGE)
            ->pluck('m.source', 'm.storage_key')
            ->all();
        $this->assertSame(['imported'], \array_values($masters));
        $this->assertSame($photo, $this->bucket->objects[\array_key_first($masters)] ?? null);
    }

    #[Test]
    public function an_image_that_failed_is_tried_again_by_the_first_run_of_the_next_day_in_london(): void
    {
        $this->shop->addDirectly(self::IMAGE);

        $downloads = [];
        foreach (['2027-06-15 00:00', '2027-06-15 06:00', '2027-06-15 12:00', '2027-06-15 18:00', '2027-06-16 00:00', '2027-06-16 06:00'] as $run) {
            $this->travelTo(CarbonImmutable::parse($run, 'Europe/London'));
            $this->audit();
            $downloads[$run] = \count($this->shop->downloads);
        }

        $this->assertSame([
            '2027-06-15 00:00' => 1,
            '2027-06-15 06:00' => 1,
            '2027-06-15 12:00' => 1,
            '2027-06-15 18:00' => 1,
            '2027-06-16 00:00' => 2,
            '2027-06-16 06:00' => 2,
        ], $downloads);
        $this->assertSame('ShopWired has no file for this image.', DB::table('catalog.product_images')->where('shopwired_image_id', self::IMAGE)->value('upload_failure_reason'));
    }

    #[Test]
    public function an_image_deleted_in_shopwired_is_no_longer_tried(): void
    {
        $this->shop->addDirectly(self::IMAGE);
        $this->shop->addDirectly(9812);
        unset($this->shop->images[self::IMAGE]);
        $this->shop->syncProduct();

        $this->audit();

        $this->assertSame([9812], $this->shop->downloads);
    }

    #[Test]
    public function a_run_logs_how_many_images_it_found_without_a_master(): void
    {
        \config(['logging.default' => 'captured', 'logging.channels.captured' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $handler = Log::channel('captured')->getLogger()->getHandlers()[0];
        $this->assertInstanceOf(TestHandler::class, $handler);
        foreach ([self::IMAGE, 9812, 9813] as $image) {
            $this->shop->addDirectly($image);
        }
        $this->addMaster(new Uuid(DB::table('catalog.product_images')->where('shopwired_image_id', 9812)->value('id')), version: 1, width: 3000, height: 3000);

        $this->audit();

        $found = \array_filter(\array_column($handler->getRecords(), 'context', 'message'), static fn(array $context): bool => isset($context['without_master']));
        $this->assertSame([2], \array_column($found, 'without_master'));
    }

    private function audit(): void
    {
        ReconcileMissingMastersJob::dispatchSync();
    }
}
