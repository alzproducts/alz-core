<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\Product\ValueObjects\ImageOutputSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Spatie\ImageOptimizer\Optimizers\Jpegoptim;
use Tests\TestCase;

#[CoversClass(ImageOutputSettings::class)]
final class ImageOutputSettingsVersionTest extends TestCase
{
    /**
     * What each settings version means. Images record the version that made their shop copy, so never edit an entry:
     * raise the version in ImageOutputSettings::current() and add one.
     */
    private const array SETTINGS_BY_VERSION = [
        1 => [
            'maxSide' => 2048,
            'maxFileBytes' => 4_000_000,
            'qualities' => [90, 85, 80, 75],
            'progressive' => true,
            'halveColourResolution' => true,
            'background' => [255, 255, 255],
            'optimizers' => [
                Jpegoptim::class => ['--strip-com', '--strip-exif', '--strip-iptc', '--strip-xmp', '--all-progressive'],
            ],
        ],
    ];

    #[Test]
    public function the_version_is_raised_with_every_change_to_a_setting(): void
    {
        $current = ImageOutputSettings::current();

        $this->assertSame(\array_key_last(self::SETTINGS_BY_VERSION), $current->version);
        $this->assertSame(self::SETTINGS_BY_VERSION[$current->version], [
            ...\array_diff_key(\get_object_vars($current), ['version' => null]),
            'optimizers' => \config('image-optimizer.optimizers'),
        ]);
    }
}
