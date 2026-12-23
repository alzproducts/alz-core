<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Imaging;

use Illuminate\Support\Facades\File;
use Intervention\Image\Drivers\Vips\Driver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\ImageManager;
use Jcupitt\Vips\Image;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use Spatie\ImageOptimizer\OptimizerChain;
use Tests\TestCase;

#[CoversNothing]
final class ImageToolsTest extends TestCase
{
    private const string FIXTURE = 'tests/Fixtures/Images/photo-640x480.jpg';

    private string $output;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->output = \sys_get_temp_dir() . '/' . \uniqid('image-tools-', true) . '.jpg';
    }

    #[Override]
    protected function tearDown(): void
    {
        File::delete($this->output);

        parent::tearDown();
    }

    #[Test]
    public function a_jpeg_is_resized_by_libvips_and_shrunk_by_jpegoptim_without_changing_a_pixel(): void
    {
        $images = $this->app->make(ImageManager::class);
        $this->assertInstanceOf(Driver::class, $images->driver);

        $images->decodePath(\base_path(self::FIXTURE))
            ->scaleDown(width: 320)
            ->encode(new JpegEncoder(quality: 90))
            ->save($this->output);

        $this->assertSame([320, 240], \array_slice((array) \getimagesize($this->output), 0, 2));
        $sizeBefore = File::size($this->output);
        $pixelsBefore = self::pixels($this->output);

        $this->app->make(OptimizerChain::class)->optimize($this->output);
        \clearstatcache();

        $this->assertLessThan($sizeBefore, File::size($this->output));
        $this->assertSame($pixelsBefore, self::pixels($this->output));
    }

    private static function pixels(string $path): string
    {
        // intentional: from a buffer, as libvips caches a file it opened by path and would return the pixels from before the rewrite
        return Image::newFromBuffer(File::get($path))->writeToMemory();
    }
}
