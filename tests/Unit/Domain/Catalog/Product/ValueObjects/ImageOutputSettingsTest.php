<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\Product\ValueObjects\ImageOutputSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webmozart\Assert\InvalidArgumentException;

#[CoversClass(ImageOutputSettings::class)]
final class ImageOutputSettingsTest extends TestCase
{
    #[Test]
    public function allows_dimensions_up_to_the_longest_side(): void
    {
        $settings = self::settings(maxSide: 100);

        self::assertTrue($settings->allowsDimensions(100, 100));
        self::assertFalse($settings->allowsDimensions(101, 100));
        self::assertFalse($settings->allowsDimensions(100, 101));
    }

    #[Test]
    public function allows_a_file_size_up_to_the_limit(): void
    {
        $settings = self::settings(maxFileBytes: 5000);

        self::assertTrue($settings->allowsFileSize(5000));
        self::assertFalse($settings->allowsFileSize(5001));
    }

    #[Test]
    public function refuses_a_zero_version(): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::settings(version: 0);
    }

    #[Test]
    public function refuses_a_zero_longest_side(): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::settings(maxSide: 0);
    }

    #[Test]
    public function refuses_a_zero_file_size_limit(): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::settings(maxFileBytes: 0);
    }

    #[Test]
    public function accepts_the_lowest_and_highest_quality(): void
    {
        self::assertSame([100, 1], self::settings(qualities: [100, 1])->qualities);
    }

    #[Test]
    #[DataProvider('qualitiesOutOfRange')]
    public function refuses_a_quality_out_of_range(int $quality): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::settings(qualities: [90, $quality]);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function qualitiesOutOfRange(): array
    {
        return ['below the lowest' => [0], 'above the highest' => [101]];
    }

    #[Test]
    public function accepts_the_lowest_and_highest_background_value(): void
    {
        self::assertSame([0, 255, 0], self::settings(background: [0, 255, 0])->background);
    }

    #[Test]
    #[DataProvider('backgroundValuesOutOfRange')]
    public function refuses_a_background_value_out_of_range(int $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        self::settings(background: [255, 255, $value]);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function backgroundValuesOutOfRange(): array
    {
        return ['below the lowest' => [-1], 'above the highest' => [256]];
    }

    /**
     * @param non-empty-list<int> $qualities
     * @param array{int, int, int} $background
     */
    private static function settings(
        int $version = 1,
        int $maxSide = 2048,
        int $maxFileBytes = 4_000_000,
        array $qualities = [90],
        array $background = [255, 255, 255],
    ): ImageOutputSettings {
        return new ImageOutputSettings($version, $maxSide, $maxFileBytes, $qualities, true, true, $background);
    }
}
