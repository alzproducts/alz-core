<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Product;

use App\Application\Catalog\Commands\CreateProductImageMasterCommand;
use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Application\Catalog\UseCases\CreateMasterUseCase;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Jobs\Catalog\UpdateProductImageShopCopyJob;
use App\Infrastructure\Jobs\Middleware\AddLogContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Jcupitt\Vips\Image;
use Monolog\Handler\TestHandler;
use Monolog\LogRecord;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Shopwired\FakeShopwiredProduct;
use Tests\Support\Storage\InMemoryS3Bucket;
use Tests\TestCase;

/**
 * The whole chain from a staff upload to the shop, with each job run as soon as it is queued.
 */
#[CoversClass(AddLogContext::class)]
final class ImagePipelineTest extends TestCase
{
    use DatabaseTransactions;

    private const int PRODUCT_ID = 2147464001;

    /** The ID ShopWired gives the image. */
    private const int NEW = 9600;

    private InMemoryS3Bucket $bucket;

    private FakeShopwiredProduct $shop;

    private Uuid $imageId;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->bucket = InMemoryS3Bucket::behindDisk('r2');
        $this->shop = FakeShopwiredProduct::install($this->bucket, self::PRODUCT_ID, self::NEW);
        $this->imageId = new Uuid(Str::uuid7()->toString());
    }

    #[Test]
    public function an_uploaded_master_reaches_the_shop_and_every_field_is_recorded(): void
    {
        $master = self::photo();

        $this->upload($master);

        $masterRow = (array) DB::table('catalog.product_image_masters')->where('product_image_id', $this->imageId->value)->sole(['storage_key', 'version', 'width', 'height', 'file_size', 'format', 'source']);
        $copyKey = "products/{$this->imageId->value}/product.jpg";
        $this->assertSame([$masterRow['storage_key'], $copyKey], \array_keys($this->bucket->objects));
        $this->assertSame($master, $this->bucket->objects[$masterRow['storage_key']]);
        $this->assertSame(['POST images'], $this->shop->writes);
        $this->assertSame(
            ['version' => 1, 'width' => 3000, 'height' => 3000, 'file_size' => \mb_strlen($master, '8bit'), 'format' => 'jpeg', 'source' => 'uploaded'],
            \array_diff_key($masterRow, ['storage_key' => true]),
        );
        $this->assertSame([
            'product_external_id' => self::PRODUCT_ID,
            'shopwired_image_id' => self::NEW,
            'shopwired_url' => FakeShopwiredProduct::url(self::NEW),
            'position' => 0,
            'shop_copy_key' => $copyKey,
            'shop_copy_width' => 2048,
            'shop_copy_height' => 2048,
            'shop_copy_file_size' => \mb_strlen($this->bucket->objects[$copyKey], '8bit'),
            'shop_copy_settings_version' => 1,
            'shop_copy_master_version' => 1,
            'live_master_version' => 1,
            'live_settings_version' => 1,
            'upload_failure_reason' => null,
        ], $this->record());
    }

    #[Test]
    public function every_step_logs_the_image_uuid(): void
    {
        \config(['logging.default' => 'captured', 'logging.channels.captured' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        $handler = Log::channel('captured')->getLogger()->getHandlers()[0];
        $this->assertInstanceOf(TestHandler::class, $handler);

        $this->upload(self::photo());

        $records = $handler->getRecords();
        $messages = \array_column($records, 'message');
        foreach (['Creating product image master', 'Making product image shop copy', 'Uploading product image to ShopWired'] as $step) {
            $this->assertContains($step, $messages);
        }
        $this->assertCount(2, \array_keys($messages, 'Job starting', true));
        // intentional: the first job logs its start before its own middleware can name the image.
        $chain = \array_slice($records, (int) \array_search('Job starting', $messages, true) + 1);
        $chain[] = $records[(int) \array_search('Creating product image master', $messages, true)];
        $unnamed = \array_filter(
            $chain,
            fn(LogRecord $record): bool => ($record->context['image_id'] ?? $record->extra['image_id'] ?? null) !== $this->imageId->value,
        );
        $this->assertSame([], \array_column($unnamed, 'message'));
    }

    #[Test]
    public function a_failed_shop_copy_keeps_the_master_and_a_retry_finishes_the_chain(): void
    {
        $master = self::photo();
        $this->bucket->refusesWrites = true;
        $this->bucket->refusedPrefix = 'products/';

        try {
            $this->upload($master);
            $this->fail('The shop copy was stored.');
        } catch (StorageOperationFailedException) {
            $this->assertSame([$master], \array_values($this->bucket->objects));
            $this->assertSame(1, DB::table('catalog.product_image_masters')->where('product_image_id', $this->imageId->value)->count());
            $this->assertSame([], $this->shop->writes);
        }

        $this->bucket->refusesWrites = false;
        UpdateProductImageShopCopyJob::dispatch($this->imageId);

        $this->assertSame(['POST images'], $this->shop->writes);
        $this->assertSame(self::NEW, $this->record()['shopwired_image_id']);
        $this->assertSame(1, $this->record()['live_master_version']);
        $this->assertSame(1, DB::table('catalog.product_image_masters')->where('product_image_id', $this->imageId->value)->count());
    }

    private function upload(string $contents): void
    {
        $this->app->make(CreateMasterUseCase::class)->execute(new CreateProductImageMasterCommand(
            $this->imageId,
            IntId::from(self::PRODUCT_ID),
            $contents,
            ProductImageMasterSource::Uploaded,
        ));
    }

    /** @return array<string, int|string|null> */
    private function record(): array
    {
        return (array) DB::table('catalog.product_images')->where('id', $this->imageId->value)->first([
            'product_external_id',
            'shopwired_image_id',
            'shopwired_url',
            'position',
            'shop_copy_key',
            'shop_copy_width',
            'shop_copy_height',
            'shop_copy_file_size',
            'shop_copy_settings_version',
            'shop_copy_master_version',
            'live_master_version',
            'live_settings_version',
            'upload_failure_reason',
        ]);
    }

    private static function photo(): string
    {
        return Image::newFromFile(\dirname(__DIR__, 5) . '/tests/Fixtures/Images/photo-640x480.jpg')
            ->thumbnail_image(3000, ['height' => 3000, 'size' => 'force'])
            ->jpegsave_buffer(['Q' => 90]);
    }
}
