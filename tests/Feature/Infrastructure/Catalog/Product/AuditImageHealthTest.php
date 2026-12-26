<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Product;

use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Application\Catalog\UseCases\AuditImageHealthUseCase;
use App\Application\Catalog\UseCases\CheckImageHealthUseCase;
use App\Application\Contracts\Catalog\CatalogSyncDispatcherInterface;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\Repositories\ProductImageHealthRepository;
use App\Infrastructure\Jobs\Catalog\ReconcileImageHealthJob;
use App\Infrastructure\Jobs\Catalog\RecordProductImageHealthJob;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Concerns\AddsProductImageMasters;
use Tests\Support\Shopwired\FakeShopwiredProduct;
use Tests\Support\Storage\InMemoryS3Bucket;
use Tests\TestCase;

#[CoversClass(AuditImageHealthUseCase::class)]
#[CoversClass(CheckImageHealthUseCase::class)]
#[CoversClass(ProductImageHealthRepository::class)]
#[CoversClass(ReconcileImageHealthJob::class)]
#[CoversClass(RecordProductImageHealthJob::class)]
final class AuditImageHealthTest extends TestCase
{
    use AddsProductImageMasters;
    use DatabaseTransactions;

    private const int PRODUCT_ID = 2147462001;

    private const int IMAGE = 9821;

    private const int OTHER_IMAGE = 9822;

    private const string MISSING = 'Live product image is missing from ShopWired';

    private const string CHANGED = 'Live product image has changed in ShopWired';

    private FakeShopwiredProduct $shop;

    private TestHandler $log;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->shop = FakeShopwiredProduct::install(InMemoryS3Bucket::behindDisk('r2'), self::PRODUCT_ID, 9900);
        DB::table('catalog.product_images')->update(['removed_at' => \now()]);

        \config(['logging.default' => 'captured', 'logging.channels.captured' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $handler = Log::channel('captured')->getLogger()->getHandlers()[0];
        $this->assertInstanceOf(TestHandler::class, $handler);
        $this->log = $handler;
    }

    #[Test]
    public function a_missing_image_is_logged_and_an_unchanged_one_is_not(): void
    {
        $missing = $this->importedImage(self::IMAGE, width: 640, height: 480);
        $this->importedImage(self::OTHER_IMAGE, width: 640, height: 480);
        $this->shop->holdFile(self::OTHER_IMAGE, self::photo());

        $this->audit();

        $this->assertSame([self::IMAGE, self::OTHER_IMAGE], $this->shop->downloads);
        $this->assertSame([[self::MISSING, $missing->value]], $this->findings());
    }

    #[Test]
    public function an_image_with_other_dimensions_than_its_record_is_logged(): void
    {
        $changed = $this->importedImage(self::IMAGE, width: 800, height: 600);
        $this->shop->holdFile(self::IMAGE, self::photo());

        $this->audit();

        $this->assertSame([[self::CHANGED, $changed->value]], $this->findings());
        $this->assertSame(['recorded' => [800, 600], 'found' => [640, 480]], $this->warnings()[0]->context['dimensions']);
    }

    #[Test]
    public function a_file_that_cannot_be_read_any_more_is_logged(): void
    {
        $changed = $this->importedImage(self::IMAGE, width: 640, height: 480);
        $this->shop->holdFile(self::IMAGE, 'not an image');

        $this->audit();

        $this->assertSame([[self::CHANGED, $changed->value]], $this->findings());
    }

    #[Test]
    public function an_uploaded_image_is_compared_with_the_shop_copy_that_is_live(): void
    {
        $image = $this->importedImage(self::IMAGE, width: 200, height: 100);
        $this->addMaster($image, version: 2, width: 3000, height: 2250);
        $this->shop->holdFile(self::IMAGE, self::photo());
        $this->record($image, ['live_master_version' => 2, 'live_settings_version' => 1] + self::shopCopy(640, 480));

        $this->audit();
        $this->assertSame([], $this->findings());

        $this->record($image, self::shopCopy(639, 480));

        $this->audit();
        $this->assertSame([[self::CHANGED, $image->value]], $this->findings());
    }

    #[Test]
    public function a_newer_shop_copy_that_is_not_live_yet_is_not_compared(): void
    {
        $image = $this->importedImage(self::IMAGE, width: 640, height: 480);
        $this->shop->holdFile(self::IMAGE, self::photo());
        $this->record($image, ['live_master_version' => 1, 'live_settings_version' => 1] + self::shopCopy(2048, 1536));

        $this->audit();

        $this->assertSame([], $this->findings());
    }

    #[Test]
    public function an_image_whose_upload_is_being_finished_is_compared_with_that_upload(): void
    {
        $image = $this->importedImage(self::IMAGE, width: 200, height: 100);
        $this->shop->holdFile(self::IMAGE, self::photo());
        DB::table('catalog.product_image_uploads')->insert([
            'product_image_id' => $image->value, 'master_version' => 2, 'settings_version' => 1, 'width' => 640, 'height' => 480,
            'known_shopwired_image_ids' => '[]', 'attempted_at' => \now(), 'shopwired_image_id' => self::IMAGE,
        ]);

        $this->audit();

        $this->assertSame([], $this->findings());
    }

    #[Test]
    public function a_file_size_is_compared_with_the_last_check_of_the_same_shopwired_image(): void
    {
        $image = $this->importedImage(self::IMAGE, width: 640, height: 480);
        $first = self::photo();
        $second = $first . 'more';
        $this->shop->holdFile(self::IMAGE, $first);

        $this->audit();
        $this->assertSame([], $this->findings());

        $this->shop->holdFile(self::IMAGE, $second);
        $this->audit();
        $this->assertSame([[self::CHANGED, $image->value]], $this->findings());
        $this->assertSame(['last_check' => \mb_strlen($first, '8bit'), 'found' => \mb_strlen($second, '8bit')], $this->warnings()[0]->context['file_size']);

        $this->log->clear();
        $this->travel(1)->weeks();
        $this->audit();
        $this->assertSame([], $this->findings());

        $this->record($image, ['checked_shopwired_image_id' => self::OTHER_IMAGE, 'checked_file_size' => 1]);
        $this->travel(1)->weeks();
        $this->audit();
        $this->assertSame([], $this->findings());
        $this->assertCount(4, $this->shop->downloads);
    }

    #[Test]
    public function an_image_replaced_during_the_download_is_not_logged(): void
    {
        $image = $this->importedImage(self::IMAGE, width: 640, height: 480);
        $this->shop->onDownload = fn() => $this->record($image, ['shopwired_image_id' => 9899]);

        $this->audit();

        $this->assertSame([self::IMAGE], $this->shop->downloads);
        $this->assertSame([], $this->findings());
    }

    #[Test]
    public function an_image_taken_off_its_product_is_not_checked(): void
    {
        $this->importedImage(self::IMAGE, width: 640, height: 480);
        unset($this->shop->images[self::IMAGE]);
        $this->shop->syncProduct();

        $this->audit();

        $this->assertSame([], $this->shop->downloads);
    }

    #[Test]
    public function the_checks_are_spread_evenly_over_four_hours(): void
    {
        foreach ([self::IMAGE, self::OTHER_IMAGE, 9823, 9824] as $id) {
            $this->shop->addDirectly($id);
        }
        $delays = [];
        $dispatcher = $this->createStub(CatalogSyncDispatcherInterface::class);
        $dispatcher->method('dispatchImageHealthCheck')->willReturnCallback(static function (Uuid $id, int $delaySeconds) use (&$delays): void {
            $delays[] = $delaySeconds;
        });
        $this->app->instance(CatalogSyncDispatcherInterface::class, $dispatcher);

        $this->audit();

        $this->assertSame([0, 3600, 7200, 10800], $delays);
    }

    private function audit(): void
    {
        ReconcileImageHealthJob::dispatchSync();
    }

    private function importedImage(int $shopwiredId, int $width, int $height): Uuid
    {
        $this->shop->addDirectly($shopwiredId);
        $imageId = new Uuid(DB::table('catalog.product_images')->where('shopwired_image_id', $shopwiredId)->value('id'));
        $this->addMaster($imageId, version: 1, width: $width, height: $height, source: ProductImageMasterSource::Imported);

        return $imageId;
    }

    /** @param array<string, int|string> $fields */
    private function record(Uuid $imageId, array $fields): void
    {
        DB::table('catalog.product_images')->where('id', $imageId->value)->update($fields);
    }

    /** @return array<string, int|string> */
    private static function shopCopy(int $width, int $height): array
    {
        return [
            'shop_copy_key' => 'products/health/product.jpg', 'shop_copy_width' => $width, 'shop_copy_height' => $height,
            'shop_copy_file_size' => 1, 'shop_copy_settings_version' => 1, 'shop_copy_master_version' => 2, 'shop_copy_made_at' => '2026-12-01 09:00:00+00',
        ];
    }

    /** @return list<array{string, string}> message and image UUID of each finding */
    private function findings(): array
    {
        return \array_map(static fn(LogRecord $record): array => [$record->message, $record->context['image_id']], $this->warnings());
    }

    /** @return list<LogRecord> */
    private function warnings(): array
    {
        return \array_values(\array_filter($this->log->getRecords(), static fn(LogRecord $record): bool => $record->level->value >= Level::Warning->value));
    }

    private static function photo(): string
    {
        return (string) \file_get_contents(\dirname(__DIR__, 5) . '/tests/Fixtures/Images/photo-640x480.jpg');
    }
}
