<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Catalog\Product;

use App\Application\Catalog\Commands\CreateProductImageMasterCommand;
use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Application\Catalog\UseCases\CreateMasterUseCase;
use App\Application\Catalog\UseCases\DeriveProductVersionUseCase;
use App\Domain\Catalog\Product\Events\ProductVersionDerivedEvent;
use App\Domain\Catalog\Product\ValueObjects\ImageOutputSettings;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\Listeners\UpdateProductImageShopCopyListener;
use App\Infrastructure\Catalog\Product\Repositories\EloquentProductImageRepository;
use App\Infrastructure\Imaging\VipsProductImageShopCopyMaker;
use App\Infrastructure\Jobs\Catalog\UpdateProductImageShopCopyJob;
use App\Infrastructure\Storage\R2ProductImageMasterStorage;
use App\Infrastructure\Storage\R2ProductImageShopCopyStorage;
use Closure;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Jcupitt\Vips\Image;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Tests\Support\Storage\InMemoryS3Bucket;
use Tests\TestCase;

#[CoversClass(UpdateProductImageShopCopyJob::class)]
#[CoversClass(UpdateProductImageShopCopyListener::class)]
#[CoversClass(DeriveProductVersionUseCase::class)]
#[CoversClass(EloquentProductImageRepository::class)]
#[CoversClass(ImageOutputSettings::class)]
#[CoversClass(R2ProductImageMasterStorage::class)]
#[CoversClass(R2ProductImageShopCopyStorage::class)]
#[CoversClass(VipsProductImageShopCopyMaker::class)]
final class DeriveProductVersionTest extends TestCase
{
    use DatabaseTransactions;

    private const int PRODUCT_ID = 2147462001;

    private const int FOUR_MB = 4_000_000;

    private const array RED = [254, 0, 0];

    private const array WHITE = [255, 255, 255];

    /** Pure sRGB red, written in Display P3. */
    private const array RED_IN_P3 = [234, 51, 35];

    /** JPEG rounding on a flat colour. */
    private const int COLOUR_TOLERANCE = 3;

    private InMemoryS3Bucket $bucket;

    private Uuid $imageId;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([ProductVersionDerivedEvent::class]);
        $this->bucket = InMemoryS3Bucket::behindDisk('r2');
        $this->imageId = new Uuid(Str::uuid7()->toString());
    }

    #[Test]
    public function a_big_p3_master_becomes_a_smaller_progressive_srgb_jpeg_without_metadata(): void
    {
        $master = self::flat(4000, 3000, self::RED_IN_P3)->jpegsave_buffer(['Q' => 95, 'profile' => 'p3']);
        $this->assertContains('exif-data', Image::newFromBuffer($master)->getFields());

        $this->upload($master);

        $copy = Image::newFromBuffer($this->shopCopy());
        $this->assertSame([2048, 1536], [$copy->width, $copy->height]);
        $this->assertSame('jpegload_buffer', $copy->get('vips-loader'));
        $this->assertSame(1, $copy->get('interlaced'));
        $this->assertSame('4:2:0', $copy->get('jpeg-chroma-subsample'));
        $this->assertSame('srgb', $copy->interpretation);
        $this->assertSame([], \array_intersect(['exif-data', 'icc-profile-data', 'xmp-data', 'iptc-data'], $copy->getFields()));
        $this->assertColour(self::RED, $copy, 1024, 768);
    }

    #[Test]
    public function a_master_with_exif_rotation_gives_an_upright_copy(): void
    {
        $redThenWhite = self::flat(150, 200, self::RED)->join(self::flat(150, 200, self::WHITE), 'horizontal')->copyMemory();
        $redThenWhite->set('orientation', 6);

        $this->upload($redThenWhite->jpegsave_buffer(['Q' => 95]));

        $copy = Image::newFromBuffer($this->shopCopy());
        $this->assertSame([200, 300], [$copy->width, $copy->height]);
        $this->assertSame(0, $copy->getType('orientation'));
        $this->assertColour(self::RED, $copy, 100, 40);
        $this->assertColour(self::WHITE, $copy, 100, 260);
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function transparentPngs(): iterable
    {
        yield '8-bit' => ['srgb', []];
        yield '16-bit' => ['rgb16', []];
        yield '16-bit with a colour profile' => ['rgb16', ['profile' => 'srgb']];
    }

    /**
     * @param array<string, string> $saveOptions
     */
    #[Test]
    #[DataProvider('transparentPngs')]
    public function a_transparent_png_gives_a_jpeg_on_white(string $interpretation, array $saveOptions): void
    {
        $transparent = self::flat(150, 200, [...self::RED, 0]);
        $solid = self::flat(150, 200, [...self::RED, 255]);
        $master = $transparent->join($solid, 'horizontal')->colourspace($interpretation)->pngsave_buffer($saveOptions);

        $this->upload($master);

        $copy = Image::newFromBuffer($this->shopCopy());
        $this->assertSame('jpegload_buffer', $copy->get('vips-loader'));
        $this->assertSame([300, 200, 3], [$copy->width, $copy->height, $copy->bands]);
        $this->assertColour(self::WHITE, $copy, 60, 100);
        $this->assertColour(self::RED, $copy, 240, 100);
    }

    /**
     * @return iterable<string, array{Closure(): string}>
     */
    public static function mastersReadyForTheShop(): iterable
    {
        yield '400 x 400 without a profile' => [static fn(): string => self::photo(400, 400)->jpegsave_buffer(['Q' => 95])];
        yield '400 x 400 with an sRGB profile' => [static fn(): string => self::photo(400, 400)->jpegsave_buffer(['Q' => 95, 'profile' => 'srgb'])];
        yield '2048 x 2048' => [static fn(): string => self::flat(2048, 2048, self::RED)->jpegsave_buffer(['Q' => 95])];
    }

    /**
     * @param Closure(): string $master
     */
    #[Test]
    #[DataProvider('mastersReadyForTheShop')]
    public function a_jpeg_master_that_meets_the_settings_is_copied_byte_for_byte(Closure $master): void
    {
        $contents = $master();

        $this->upload($contents);

        $this->assertSame($contents, $this->shopCopy());
    }

    /**
     * @return iterable<string, array{Closure(): string}>
     */
    public static function smallMastersThatNeedWork(): iterable
    {
        yield 'Display P3 JPEG' => [static fn(): string => self::flat(400, 400, self::RED_IN_P3)->jpegsave_buffer(['Q' => 95, 'profile' => 'p3'])];
        yield 'CMYK JPEG' => [static fn(): string => self::flat(400, 400, self::RED)->icc_transform('cmyk', ['input_profile' => 'srgb'])->jpegsave_buffer(['Q' => 95, 'profile' => 'cmyk'])];
        yield 'greyscale JPEG' => [static fn(): string => self::flat(400, 400, [90])->jpegsave_buffer(['Q' => 95])];
        yield '16-bit PNG' => [static fn(): string => self::flat(400, 400, self::RED)->colourspace('rgb16')->pngsave_buffer()];
    }

    /**
     * @param Closure(): string $master
     */
    #[Test]
    #[DataProvider('smallMastersThatNeedWork')]
    public function a_small_master_in_another_format_or_colour_space_becomes_an_srgb_jpeg_of_the_same_size(Closure $master): void
    {
        $this->upload($master());

        $copy = Image::newFromBuffer($this->shopCopy());
        $this->assertSame('jpegload_buffer', $copy->get('vips-loader'));
        $this->assertSame([400, 400, 3, 'srgb'], [$copy->width, $copy->height, $copy->bands, $copy->interpretation]);
    }

    #[Test]
    public function a_copy_over_4_mb_at_the_best_quality_is_saved_at_a_lower_one(): void
    {
        $noise = self::blackAndWhiteNoise(2048);
        $first = $noise->jpegsave_buffer(['Q' => 90, 'interlace' => true, 'subsample_mode' => 'on', 'keep' => 'none']);
        $this->assertGreaterThan(self::FOUR_MB, self::bytes($first));

        $this->upload($noise->pngsave_buffer());

        $copy = $this->shopCopy();
        $this->assertLessThanOrEqual(self::FOUR_MB, self::bytes($copy));
        $this->assertSame([2048, 2048], \array_slice((array) \getimagesizefromstring($copy), 0, 2));
    }

    #[Test]
    public function the_record_describes_the_copy_and_one_event_names_the_image(): void
    {
        $this->upload(self::flat(4000, 3000, self::RED)->jpegsave_buffer());

        $this->assertSame([
            'shop_copy_key' => $this->shopCopyKey(),
            'shop_copy_width' => 2048,
            'shop_copy_height' => 1536,
            'shop_copy_file_size' => self::bytes($this->shopCopy()),
            'shop_copy_settings_version' => ImageOutputSettings::current()->version,
            'shop_copy_master_version' => 1,
        ], $this->recordedCopy());

        Event::assertDispatchedOnce(ProductVersionDerivedEvent::class);
        Event::assertDispatched(ProductVersionDerivedEvent::class, fn(ProductVersionDerivedEvent $event): bool => $event->imageId->equals($this->imageId));
    }

    #[Test]
    public function a_job_queued_for_an_older_master_makes_the_copy_from_the_current_one(): void
    {
        Queue::fake();
        $this->upload(self::photo(400, 400)->jpegsave_buffer());
        $jobs = Queue::pushedJobs()[UpdateProductImageShopCopyJob::class];
        $this->assertSame('bulk', $jobs[0]['queue']);
        $second = self::photo(300, 200)->jpegsave_buffer();
        $this->upload($second);

        $this->app->call([$jobs[0]['job'], 'handle']);

        $this->assertSame($second, $this->shopCopy());
        $this->assertSame(2, $this->recordedCopy()['shop_copy_master_version']);
    }

    #[Test]
    public function a_run_does_nothing_while_another_run_for_the_image_is_active(): void
    {
        $lock = Cache::lock(new WithoutOverlapping($this->imageId->value)->getLockKey(new UpdateProductImageShopCopyJob($this->imageId)), 60);
        $lock->get();

        $this->upload(self::photo(400, 400)->jpegsave_buffer());

        $this->assertArrayNotHasKey($this->shopCopyKey(), $this->bucket->objects);

        $lock->release();
        UpdateProductImageShopCopyJob::dispatchSync($this->imageId);

        $this->assertArrayHasKey($this->shopCopyKey(), $this->bucket->objects);
    }

    #[Test]
    public function the_master_is_unchanged_after_a_run(): void
    {
        $master = self::flat(4000, 3000, self::RED)->jpegsave_buffer();

        $this->upload($master);

        $this->assertCount(2, $this->bucket->objects);
        $this->assertSame([$master], \array_values($this->storedMasters()));
    }

    #[Test]
    public function a_failed_run_changes_nothing_and_a_retry_makes_the_copy(): void
    {
        Queue::fake();
        $master = self::flat(4000, 3000, self::RED)->jpegsave_buffer();
        $this->upload($master);
        $this->bucket->refusesWrites = true;

        try {
            $this->derive();
            $this->fail('The copy was stored.');
        } catch (StorageOperationFailedException) {
            $this->assertSame([$master], \array_values($this->bucket->objects));
            $this->assertSame([null], \array_values(\array_unique($this->recordedCopy())));
            Event::assertNotDispatched(ProductVersionDerivedEvent::class);
        }

        $this->bucket->refusesWrites = false;
        $this->derive();

        $this->assertSame([$master], \array_values($this->storedMasters()));
        $this->assertSame(1, $this->recordedCopy()['shop_copy_master_version']);
    }

    #[Test]
    public function a_copy_that_cannot_be_optimised_is_still_saved(): void
    {
        \config(['image-optimizer.binary_path' => '/nowhere/']);
        Log::spy();

        $this->upload(self::photo(400, 400)->pngsave_buffer());

        $this->assertSame([400, 400], \array_slice((array) \getimagesizefromstring($this->shopCopy()), 0, 2));
        Log::shouldHaveReceived('warning')->once()->withArgs(static fn(string $message): bool => $message === 'Shop copy not optimised');
    }

    /**
     * @return iterable<string, array{Closure(): string}>
     */
    public static function mastersCutOffInStorage(): iterable
    {
        yield 'one copied as it is' => [static fn(): string => self::photo(400, 400)->jpegsave_buffer()];
        yield 'one that is resized' => [static fn(): string => self::photo(640, 480)->resize(6)->jpegsave_buffer()];
    }

    /**
     * @param Closure(): string $master
     */
    #[Test]
    #[DataProvider('mastersCutOffInStorage')]
    public function a_master_damaged_in_storage_gives_no_copy(Closure $master): void
    {
        Queue::fake();
        $this->upload($master());
        $this->bucket->objects = \array_map(
            static fn(string $stored): string => \mb_strcut($stored, 0, self::bytes($stored) - 500, '8bit'),
            $this->bucket->objects,
        );

        $job = new UpdateProductImageShopCopyJob($this->imageId)->withFakeQueueInteractions();
        $this->app->call([$job, 'handle']);

        $job->assertFailedWith(ValidationFailedException::class);
        $this->assertArrayNotHasKey($this->shopCopyKey(), $this->bucket->objects);
        $this->assertNull($this->recordedCopy()['shop_copy_key']);
        $this->assertSame('The image cannot be read.', DB::table('catalog.product_images')->where('id', $this->imageId->value)->value('upload_failure_reason'));
        Event::assertNotDispatched(ProductVersionDerivedEvent::class);
    }

    /**
     * Creating the master fires the event that queues the job, which runs at once unless the queue is faked.
     */
    private function upload(string $contents): void
    {
        $this->app->make(CreateMasterUseCase::class)->execute(new CreateProductImageMasterCommand(
            $this->imageId,
            IntId::from(self::PRODUCT_ID),
            $contents,
            ProductImageMasterSource::Uploaded,
        ));
    }

    private function derive(): void
    {
        $this->app->call([new UpdateProductImageShopCopyJob($this->imageId), 'handle']);
    }

    private function shopCopyKey(): string
    {
        return "products/{$this->imageId->value}/product.jpg";
    }

    private function shopCopy(): string
    {
        $this->assertArrayHasKey($this->shopCopyKey(), $this->bucket->objects);

        return $this->bucket->objects[$this->shopCopyKey()];
    }

    /** @return array<string, string> */
    private function storedMasters(): array
    {
        return \array_filter(
            $this->bucket->objects,
            static fn(string $key): bool => \str_starts_with($key, 'masters/'),
            \ARRAY_FILTER_USE_KEY,
        );
    }

    /** @return array<string, int|string|null> */
    private function recordedCopy(): array
    {
        return (array) DB::table('catalog.product_images')->where('id', $this->imageId->value)->first([
            'shop_copy_key',
            'shop_copy_width',
            'shop_copy_height',
            'shop_copy_file_size',
            'shop_copy_settings_version',
            'shop_copy_master_version',
        ]);
    }

    /**
     * @param list<int> $expected
     */
    private function assertColour(array $expected, Image $image, int $x, int $y): void
    {
        foreach ($image->getpoint($x, $y) as $band => $value) {
            $this->assertEqualsWithDelta($expected[$band], $value, self::COLOUR_TOLERANCE, "Band {$band} at {$x}, {$y}");
        }
    }

    /**
     * @param non-empty-list<int> $colour one value per band
     */
    private static function flat(int $width, int $height, array $colour): Image
    {
        return Image::black($width, $height)
            ->newFromImage($colour)
            ->cast('uchar')
            ->copy(['interpretation' => \count($colour) < 3 ? 'b-w' : 'srgb']);
    }

    private static function photo(int $width, int $height): Image
    {
        return Image::newFromFile(\dirname(__DIR__, 5) . '/tests/Fixtures/Images/photo-640x480.jpg')->crop(0, 0, $width, $height);
    }

    /**
     * The most detail a JPEG can be asked to hold: every channel of every pixel is black or white at random.
     */
    private static function blackAndWhiteNoise(int $side): Image
    {
        $random = new Randomizer(new Xoshiro256StarStar(1))->getBytes($side * $side * 3);

        return Image::newFromMemory($random, $side, $side, 3, 'uchar')
            ->moreEq(128)
            ->ifthenelse(255, 0)
            ->cast('uchar')
            ->copy(['interpretation' => 'srgb'])
            ->copyMemory();
    }

    private static function bytes(string $contents): int
    {
        return \mb_strlen($contents, '8bit');
    }
}
