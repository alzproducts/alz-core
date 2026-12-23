<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Product;

use App\Application\Catalog\Commands\CreateProductImageMasterCommand;
use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Application\Catalog\UseCases\CreateMasterUseCase;
use App\Application\Contracts\Catalog\ProductImageFileInspectorInterface;
use App\Domain\Catalog\Product\Events\MasterCreatedEvent;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\Product\Repositories\EloquentProductImageRepository;
use App\Infrastructure\Imaging\VipsProductImageFileInspector;
use App\Infrastructure\Storage\R2ProductImageMasterStorage;
use Closure;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\Storage\InMemoryS3Bucket;
use Tests\TestCase;

#[CoversClass(CreateMasterUseCase::class)]
#[CoversClass(EloquentProductImageRepository::class)]
#[CoversClass(R2ProductImageMasterStorage::class)]
#[CoversClass(VipsProductImageFileInspector::class)]
final class CreateMasterTest extends TestCase
{
    use DatabaseTransactions;

    private const int PRODUCT_ID = 2147462001;

    private const int MAX_FILE_BYTES = 20_000_000;

    /** 320 x 240 pixels as stored, turned upright by its EXIF orientation, with a Display P3 profile. */
    private const string ROTATED_JPEG = 'rotated-p3-320x240.jpg';

    private const string PNG = 'transparent-64x48.png';

    private InMemoryS3Bucket $bucket;

    private Uuid $imageId;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([MasterCreatedEvent::class]);
        $this->bucket = InMemoryS3Bucket::behindDisk('r2');
        $this->imageId = new Uuid(Str::uuid7()->toString());
    }

    #[Override]
    protected function tearDown(): void
    {
        Str::createUuidsNormally();

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function acceptedFiles(): iterable
    {
        yield 'JPEG with EXIF rotation and a colour profile' => [self::ROTATED_JPEG, 'jpg'];
        yield 'PNG' => [self::PNG, 'png'];
    }

    #[Test]
    #[DataProvider('acceptedFiles')]
    public function the_stored_object_is_byte_for_byte_the_file_received(string $fixture, string $extension): void
    {
        $this->createMaster(self::fixture($fixture));

        $key = \array_key_first($this->bucket->objects);
        $this->assertMatchesRegularExpression("#^masters/{$this->imageId->value}/[0-9a-f-]{36}\.{$extension}$#", $key);
        $this->assertSame([$key => self::fixture($fixture)], $this->bucket->objects);
    }

    #[Test]
    public function a_second_upload_is_stored_under_a_new_key_beside_the_first(): void
    {
        $this->createMaster(self::fixture(self::ROTATED_JPEG));
        $first = $this->bucket->objects;

        $this->createMaster(self::fixture(self::PNG));

        $second = \array_diff_key($this->bucket->objects, $first);
        $this->assertSame([self::fixture(self::PNG)], \array_values($second));
        $this->assertSame([...$first, ...$second], $this->bucket->objects);
        $this->assertSame([1 => \array_key_first($first), 2 => \array_key_first($second)], $this->recordedKeys());
    }

    #[Test]
    public function a_write_to_an_existing_key_is_refused_and_leaves_its_bytes_unchanged(): void
    {
        Str::freezeUuids();
        $this->createMaster(self::fixture(self::ROTATED_JPEG));
        $stored = $this->bucket->objects;

        try {
            $this->createMaster(self::fixture('photo-640x480.jpg'));
            $this->fail('A file already stored was written again.');
        } catch (StorageOperationFailedException $e) {
            $this->assertSame(\array_key_first($stored), $e->path);
        }

        $this->assertSame($stored, $this->bucket->objects);
        $this->assertCount(1, $this->recordedKeys());
    }

    /**
     * @return iterable<string, array{Closure(): string}>
     */
    public static function rejectedFiles(): iterable
    {
        yield '20,000,001 bytes' => [static fn(): string => \mb_str_pad(self::fixture(self::ROTATED_JPEG), self::MAX_FILE_BYTES + 1, "\0", encoding: '8bit')];
        yield 'WebP' => [static fn(): string => self::fixture('photo-64x48.webp')];
        yield 'JPEG cut off halfway' => [static fn(): string => \mb_strcut(self::fixture(self::ROTATED_JPEG), 0, 6_000, '8bit')];
    }

    /**
     * @param Closure(): string $contents
     */
    #[Test]
    #[DataProvider('rejectedFiles')]
    public function an_unusable_file_is_rejected_with_nothing_stored_or_recorded(Closure $contents): void
    {
        try {
            $this->createMaster($contents());
            $this->fail('The file was accepted.');
        } catch (ValidationFailedException) {
            $this->assertNothingKept();
        }
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function damagedFiles(): iterable
    {
        yield 'JPEG without its last 1%' => ['photo-640x480.jpg', 28_287, ''];
        yield 'PNG without its last 10%' => [self::PNG, 9_226, ''];
        yield 'PNG with a wrong byte halfway' => [self::PNG, 5_000, '?'];
    }

    #[Test]
    #[DataProvider('damagedFiles')]
    public function a_slightly_damaged_file_is_refused_on_every_attempt(string $fixture, int $keptBytes, string $wrongByte): void
    {
        $original = self::fixture($fixture);
        $damaged = \mb_strcut($original, 0, $keptBytes, '8bit')
            . ($wrongByte === '' ? '' : $wrongByte . \mb_strcut($original, $keptBytes + 1, null, '8bit'));

        $refusals = 0;
        for ($attempt = 0; $attempt < 20; $attempt++) {
            try {
                $this->app->make(ProductImageFileInspectorInterface::class)->inspect($damaged);
            } catch (ValidationFailedException) {
                $refusals++;
            }
        }

        $this->assertNotSame($original, $damaged);
        $this->assertSame(20, $refusals);
    }

    #[Test]
    public function a_file_of_exactly_20_000_000_bytes_is_accepted(): void
    {
        $this->createMaster(\mb_str_pad(self::fixture(self::ROTATED_JPEG), self::MAX_FILE_BYTES, "\0", encoding: '8bit'));

        $this->assertSame(self::MAX_FILE_BYTES, $this->masters()[0]->file_size);
    }

    #[Test]
    public function the_record_describes_the_file_and_one_event_names_the_image(): void
    {
        $this->createMaster(self::fixture(self::ROTATED_JPEG), ProductImageMasterSource::Imported);

        $this->assertSame([[
            'version' => 1,
            'storage_key' => \array_key_first($this->bucket->objects),
            'width' => 320,
            'height' => 240,
            'file_size' => File::size(self::path(self::ROTATED_JPEG)),
            'format' => 'jpeg',
            'source' => 'imported',
        ]], \array_map(
            static fn(object $master): array => \array_diff_key((array) $master, ['id' => 0]),
            $this->masters(),
        ));
        $this->assertStringContainsString($this->masters()[0]->id, $this->masters()[0]->storage_key);
        $this->assertSame(self::PRODUCT_ID, DB::table('catalog.product_images')->where('id', $this->imageId->value)->value('product_external_id'));

        Event::assertDispatchedOnce(MasterCreatedEvent::class);
        Event::assertDispatched(MasterCreatedEvent::class, fn(MasterCreatedEvent $event): bool => $event->imageId->equals($this->imageId));
    }

    #[Test]
    public function an_upload_that_failed_before_it_was_recorded_succeeds_on_retry(): void
    {
        $this->createMaster(self::fixture(self::PNG));
        $this->failNextMasterInsert();

        try {
            $this->createMaster(self::fixture(self::ROTATED_JPEG));
            $this->fail('The record was added.');
        } catch (RuntimeException $e) {
            $this->assertSame('The process stopped.', $e->getMessage());
        }

        $this->assertCount(2, $this->bucket->objects);
        $this->assertCount(1, $this->recordedKeys());
        Event::assertDispatchedOnce(MasterCreatedEvent::class);

        $this->createMaster(self::fixture(self::ROTATED_JPEG));

        $this->assertSame([1, 2], \array_keys($this->recordedKeys()));
        $this->assertSame(\array_key_last($this->bucket->objects), $this->recordedKeys()[2]);
        $this->assertCount(3, $this->bucket->objects);
    }

    #[Test]
    public function a_failed_storage_write_leaves_no_record_and_no_event(): void
    {
        $this->bucket->refusesWrites = true;

        try {
            $this->createMaster(self::fixture(self::ROTATED_JPEG));
            $this->fail('The write succeeded.');
        } catch (StorageOperationFailedException) {
            $this->assertNothingKept();
        }
    }

    #[Test]
    public function an_image_of_another_product_gets_no_master(): void
    {
        $this->createMaster(self::fixture(self::PNG));

        try {
            $this->createMaster(self::fixture(self::ROTATED_JPEG), productId: self::PRODUCT_ID + 1);
            $this->fail('The master was added.');
        } catch (RecordNotFoundException) {
            $this->assertCount(1, $this->recordedKeys());
            Event::assertDispatchedOnce(MasterCreatedEvent::class);
        }
    }

    private function createMaster(
        string $contents,
        ProductImageMasterSource $source = ProductImageMasterSource::Uploaded,
        int $productId = self::PRODUCT_ID,
    ): void {
        $this->app->make(CreateMasterUseCase::class)->execute(
            new CreateProductImageMasterCommand($this->imageId, IntId::from($productId), $contents, $source),
        );
    }

    private function failNextMasterInsert(): void
    {
        $failed = false;

        DB::connection()->beforeExecuting(static function (string $sql) use (&$failed): void {
            if (! $failed && \str_starts_with($sql, 'insert into "catalog"."product_image_masters"')) {
                $failed = true;

                throw new RuntimeException('The process stopped.');
            }
        });
    }

    private function assertNothingKept(): void
    {
        $this->assertSame([], $this->bucket->objects);
        $this->assertSame([], $this->masters());
        $this->assertFalse(DB::table('catalog.product_images')->where('id', $this->imageId->value)->exists());
        Event::assertNotDispatched(MasterCreatedEvent::class);
    }

    /** @return array<int, string> version => storage key */
    private function recordedKeys(): array
    {
        return \array_column($this->masters(), 'storage_key', 'version');
    }

    /** @return list<object> */
    private function masters(): array
    {
        return DB::table('catalog.product_image_masters')
            ->where('product_image_id', $this->imageId->value)
            ->orderBy('version')
            ->get(['id', 'version', 'storage_key', 'width', 'height', 'file_size', 'format', 'source'])
            ->all();
    }

    private static function fixture(string $name): string
    {
        return (string) \file_get_contents(self::path($name));
    }

    private static function path(string $name): string
    {
        return \dirname(__DIR__, 5) . "/tests/Fixtures/Images/{$name}";
    }
}
