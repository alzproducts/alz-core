<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use Webmozart\Assert\Assert;

/**
 * How a master is turned into its shop copy.
 */
final readonly class ImageOutputSettings
{
    /**
     * @param int $version Raised with every change to a setting here or in config/image-optimizer.php
     * @param int $maxSide Pixels
     * @param int $maxFileBytes ShopWired refuses files over 4 MB
     * @param non-empty-list<int> $qualities JPEG qualities, tried in order until the file is small enough
     * @param array{int, int, int} $background RGB colour put behind transparent pixels
     */
    public function __construct(
        public int $version,
        public int $maxSide,
        public int $maxFileBytes,
        public array $qualities,
        public bool $progressive,
        public bool $halveColourResolution,
        public array $background,
    ) {
        Assert::positiveInteger($version);
        Assert::positiveInteger($maxSide);
        Assert::positiveInteger($maxFileBytes);
        Assert::allRange($qualities, 1, 100);
        Assert::allRange($background, 0, 255);
    }

    public static function current(): self
    {
        return new self(
            version: 1,
            maxSide: 2048,
            maxFileBytes: 4_000_000,
            qualities: [90, 85, 80, 75],
            progressive: true,
            halveColourResolution: true,
            background: [255, 255, 255],
        );
    }

    public function allowsDimensions(int $width, int $height): bool
    {
        return \max($width, $height) <= $this->maxSide;
    }

    public function allowsFileSize(int $bytes): bool
    {
        return $bytes <= $this->maxFileBytes;
    }
}
