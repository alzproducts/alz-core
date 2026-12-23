<?php

declare(strict_types=1);

namespace App\Infrastructure\Imaging;

use App\Application\Catalog\DTOs\ProductImageShopCopyDTO;
use App\Application\Contracts\Catalog\ProductImageShopCopyMakerInterface;
use App\Domain\Catalog\Product\ValueObjects\ImageOutputSettings;
use App\Domain\Exceptions\ValidationFailedException;
use ErrorException;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Jcupitt\Vips\Config;
use Jcupitt\Vips\Exception as VipsException;
use Jcupitt\Vips\Image;
use Jcupitt\Vips\Interpretation;
use Psr\Log\LoggerInterface;
use Spatie\ImageOptimizer\OptimizerChain;
use Throwable;

final readonly class VipsProductImageShopCopyMaker implements ProductImageShopCopyMakerInterface
{
    private const string JPEG_LOADER = 'jpegload_buffer';

    private const string SRGB = 'srgb';

    private const int UPRIGHT = 1;

    /** Published sRGB profiles differ from libvips' own by up to 2 levels of 255 per channel; Display P3 and Adobe RGB by over 80. */
    private const int SRGB_TOLERANCE = 3;

    public function __construct(
        private OptimizerChain $optimizers,
        private Filesystem $files,
        private LoggerInterface $logger,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws ValidationFailedException
     */
    public function make(string $master, ImageOutputSettings $settings): ProductImageShopCopyDTO
    {
        // intentional: libvips' operation cache would keep the last files in a long-lived worker's memory.
        Config::cacheSetMax(0);

        try {
            $stored = Image::newFromBuffer($master);

            return self::meetsSettings($stored, \mb_strlen($master, '8bit'), $settings)
                ? new ProductImageShopCopyDTO($master, $stored->width, $stored->height)
                : $this->encode(self::shopImage($master, $settings), $settings);
        } catch (VipsException $e) {
            throw new ValidationFailedException('The master cannot be read.', previous: $e);
        }
    }

    /**
     * @throws VipsException
     */
    private static function meetsSettings(Image $stored, int $fileSize, ImageOutputSettings $settings): bool
    {
        return $stored->get('vips-loader') === self::JPEG_LOADER
            && $settings->allowsFileSize($fileSize)
            && $settings->allowsDimensions($stored->width, $stored->height)
            && self::isUpright($stored)
            && self::isSrgb($stored);
    }

    /**
     * @throws VipsException
     */
    private static function isUpright(Image $image): bool
    {
        return $image->getType('orientation') === 0 || $image->get('orientation') === self::UPRIGHT;
    }

    /**
     * Compares colours, because an sRGB profile has no reliable name.
     *
     * @throws VipsException
     */
    private static function isSrgb(Image $image): bool
    {
        if ($image->interpretation !== Interpretation::SRGB) {
            return false;
        }

        return $image->getType('icc-profile-data') === 0
            || $image->icc_transform(self::SRGB, ['embedded' => true])->subtract($image)->abs()->max() <= self::SRGB_TOLERANCE;
    }

    /**
     * Upright, in sRGB, within the maximum side and without transparency.
     *
     * @throws VipsException
     */
    private static function shopImage(string $master, ImageOutputSettings $settings): Image
    {
        $image = Image::thumbnail_buffer($master, $settings->maxSide, [
            'height' => $settings->maxSide,
            'size' => 'down',
            'export_profile' => self::SRGB,
        ]);

        // intentional: a 16-bit master with a profile is still 16-bit here, where a background of 255 is almost black.
        $image = $image->colourspace(Interpretation::SRGB);

        // intentional: in memory, so each quality tried does not decode the master again.
        return ($image->hasAlpha() ? $image->flatten(['background' => $settings->background]) : $image)->copyMemory();
    }

    /**
     * @throws ValidationFailedException
     * @throws VipsException
     */
    private function encode(Image $image, ImageOutputSettings $settings): ProductImageShopCopyDTO
    {
        foreach ($settings->qualities as $quality) {
            $contents = $this->optimize($image->jpegsave_buffer([
                'Q' => $quality,
                'interlace' => $settings->progressive,
                // intentional: named, because libvips keeps full colour resolution from quality 90 up.
                'subsample_mode' => $settings->halveColourResolution ? 'on' : 'off',
                'keep' => 'none',
            ]));

            $copy = new ProductImageShopCopyDTO($contents, $image->width, $image->height);

            if ($settings->allowsFileSize($copy->fileSize())) {
                return $copy;
            }
        }

        throw new ValidationFailedException('The shop copy is too big at every quality.');
    }

    /**
     * Returns the file as it came when it cannot be optimised: it is still a good shop copy, only a little bigger.
     */
    private function optimize(string $jpeg): string
    {
        $path = \sys_get_temp_dir() . '/shop_copy_' . Str::uuid7()->toString();

        try {
            $this->files->put($path, $jpeg);
            $this->optimizers->throws($this->logNotOptimised(...));
            $this->optimizers->optimize($path);

            return $this->files->get($path);
        } catch (ErrorException|FileNotFoundException $e) {
            $this->logNotOptimised($e);

            return $jpeg;
        } finally {
            $this->files->delete($path);
        }
    }

    private function logNotOptimised(Throwable $e): void
    {
        $this->logger->warning('Shop copy not optimised', ['error' => $e->getMessage()]);
    }
}
