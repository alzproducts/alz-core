<?php

declare(strict_types=1);

namespace App\Infrastructure\Imaging;

use App\Application\Catalog\DTOs\ProductImageFileDetailsDTO;
use App\Application\Catalog\Enums\ProductImageMasterFormat;
use App\Application\Contracts\Catalog\ProductImageFileInspectorInterface;
use App\Domain\Exceptions\ValidationFailedException;
use Jcupitt\Vips\Config;
use Jcupitt\Vips\Exception as VipsException;
use Jcupitt\Vips\Image;

final readonly class VipsProductImageFileInspector implements ProductImageFileInspectorInterface
{
    /** Far above any product photo. A PNG of a few hundred kilobytes can hold billions of pixels and block a web worker. */
    private const int MAX_PIXELS = 100_000_000;

    private const string JPEG_SIGNATURE = "\xFF\xD8\xFF";

    private const string PNG_SIGNATURE = "\x89PNG\r\n\x1A\n";

    /**
     * intentional: without fail_on, libvips fills the missing part of a truncated file with grey and reports success.
     * Not 'warning', which also refuses usable phone photos with stray bytes.
     */
    private const array LOAD_OPTIONS = ['access' => 'sequential', 'fail_on' => 'error'];

    /**
     * {@inheritDoc}
     *
     * @throws ValidationFailedException
     */
    public function inspect(string $contents): ProductImageFileDetailsDTO
    {
        $format = self::format($contents);

        // intentional: libvips' operation cache would keep the last files in a long-lived worker's memory.
        Config::cacheSetMax(0);

        try {
            $image = match ($format) {
                ProductImageMasterFormat::Jpeg => Image::jpegload_buffer($contents, self::LOAD_OPTIONS),
                ProductImageMasterFormat::Png => Image::pngload_buffer($contents, self::LOAD_OPTIONS),
            };

            self::requireDecodableSize($image);
            self::decodeEveryPixel($image);

            return new ProductImageFileDetailsDTO($format, $image->width, $image->height, \mb_strlen($contents, '8bit'));
        } catch (VipsException $e) {
            throw new ValidationFailedException('The image cannot be read.', previous: $e);
        }
    }

    /**
     * @throws ValidationFailedException
     */
    private static function requireDecodableSize(Image $image): void
    {
        if ($image->width * $image->height > self::MAX_PIXELS) {
            throw new ValidationFailedException('The image is over 100 megapixels.');
        }
    }

    /**
     * @throws VipsException
     */
    private static function decodeEveryPixel(Image $image): void
    {
        // intentional: one thread, because with several libvips can finish without reporting an error in the last rows.
        $singleThreaded = $image->copy();
        $singleThreaded->set('concurrency', 1);

        // intentional: loading reads only the header; the average needs every pixel.
        $singleThreaded->avg();
    }

    /**
     * @throws ValidationFailedException
     */
    private static function format(string $contents): ProductImageMasterFormat
    {
        return match (true) {
            \str_starts_with($contents, self::JPEG_SIGNATURE) => ProductImageMasterFormat::Jpeg,
            \str_starts_with($contents, self::PNG_SIGNATURE) => ProductImageMasterFormat::Png,
            default => throw new ValidationFailedException('The image is not a JPEG or PNG.'),
        };
    }
}
