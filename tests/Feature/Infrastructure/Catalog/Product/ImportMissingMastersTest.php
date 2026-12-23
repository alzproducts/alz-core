<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Product;

use App\Application\Catalog\UseCases\ImportMissingMastersUseCase;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\Dispatchers\QueuedCatalogSyncDispatcher;
use App\Infrastructure\Catalog\Product\Repositories\EloquentProductImageImportRepository;
use App\Infrastructure\Jobs\Catalog\RecordImportedProductImageJob;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Tests\Feature\Concerns\AddsProductImageMasters;
use Tests\Support\Shopwired\FakeShopwiredProduct;
use Tests\Support\Storage\InMemoryS3Bucket;
use Tests\TestCase;

#[CoversClass(EloquentProductImageImportRepository::class)]
#[CoversClass(ImportMissingMastersUseCase::class)]
#[CoversClass(QueuedCatalogSyncDispatcher::class)]
#[CoversClass(ServiceRateLimiter::class)]
final class ImportMissingMastersTest extends TestCase
{
    use AddsProductImageMasters;
    use DatabaseTransactions;

    private const int PRODUCT_ID = 2147462001;

    private FakeShopwiredProduct $shop;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        $this->shop = FakeShopwiredProduct::install(InMemoryS3Bucket::behindDisk('r2'), self::PRODUCT_ID, 9900);
        DB::table('catalog.product_images')->whereNotNull('shopwired_image_id')->update(['shopwired_image_id' => null]);
    }

    #[Test]
    public function a_second_run_imports_only_the_images_still_without_a_master(): void
    {
        $this->addMaster($this->shopImage(9811), version: 1, width: 3000, height: 3000);
        $this->shopImage(9812, self::photo());
        $this->shopImage(9813);

        $this->importMissing();
        $this->assertSame([9812, 9813], $this->shop->downloads);

        $this->shop->downloads = [];
        $this->travel(1)->days();
        $this->importMissing();

        $this->assertSame([9813], $this->shop->downloads);
    }

    #[Test]
    public function no_more_than_two_images_are_downloaded_in_a_second(): void
    {
        $this->shopImage(9811, self::photo());
        $this->shopImage(9812, self::photo());
        $third = $this->shopImage(9813, self::photo());

        $this->importMissing();
        $this->assertSame([9811, 9812], $this->shop->downloads);

        $this->travel(1)->seconds();
        RecordImportedProductImageJob::dispatchSync($third);

        $this->assertSame([9811, 9812, 9813], $this->shop->downloads);
    }

    #[Test]
    public function the_jobs_of_a_run_start_two_a_second_on_the_bulk_queue(): void
    {
        Queue::fake();
        foreach ([9811, 9812, 9813, 9814, 9815] as $shopwiredId) {
            $this->shopImage($shopwiredId);
        }

        $this->importMissing();

        $jobs = Queue::pushed(RecordImportedProductImageJob::class);
        $this->assertSame([0, 0, 1, 1, 2], $jobs->pluck('delay')->all());
        $this->assertSame(['bulk'], $jobs->pluck('queue')->unique()->all());
    }

    #[Test]
    public function a_run_logs_how_many_images_are_imported_waiting_and_failed(): void
    {
        $this->shopImage(9811, self::photo());
        $this->shopImage(9812);
        $this->importMissing();
        $this->shopImage(9813);
        $this->shopImage(9814);
        Queue::fake();
        $logger = $this->createMock(LoggerInterface::class);
        $logged = [];
        $logger->method('info')->willReturnCallback(static function (string $message, array $context = []) use (&$logged): void {
            $logged[$message] = $context;
        });
        $this->app->instance(LoggerInterface::class, $logger);

        $this->importMissing();

        $this->assertSame(['queued' => 2, 'without_master' => 3, 'imported' => 1, 'waiting' => 2, 'failed' => 1], $logged['Product image imports queued']);
    }

    private function importMissing(): void
    {
        $this->app->make(ImportMissingMastersUseCase::class)->execute(\now()->toDateTimeImmutable());
    }

    private function shopImage(int $shopwiredId, ?string $file = null): Uuid
    {
        if ($file !== null) {
            $this->shop->holdFile($shopwiredId, $file);
        }

        $this->shop->addDirectly($shopwiredId);

        return new Uuid(DB::table('catalog.product_images')->where('shopwired_image_id', $shopwiredId)->value('id'));
    }

    private static function photo(): string
    {
        return (string) \file_get_contents(\dirname(__DIR__, 5) . '/tests/Fixtures/Images/photo-640x480.jpg');
    }
}
