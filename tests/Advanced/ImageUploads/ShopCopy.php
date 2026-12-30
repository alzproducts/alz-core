<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageUploads;

use App\Domain\ValueObjects\Uuid;
use Webmozart\Assert\Assert;

/**
 * One version of an image's shop copy. Its link and its file both name it, so the shop can tell whose picture it was sent.
 */
final readonly class ShopCopy
{
    /** @var non-empty-list<array{int, int}> two sizes only, so that different copies often share one */
    public const array SIZES = [[800, 800], [800, 600]];

    private const string LINK = 'https://files.example.com/';

    public function __construct(
        public string $imageId,
        public int $version,
        public int $width,
        public int $height,
    ) {}

    public function link(): string
    {
        return self::LINK . "{$this->imageId}/{$this->version}/{$this->width}/{$this->height}";
    }

    public static function behind(string $link): self
    {
        Assert::startsWith($link, self::LINK);
        [$imageId, $version, $width, $height] = \explode('/', \mb_substr($link, \mb_strlen(self::LINK))) + ['', '', '', ''];

        return new self($imageId, (int) $version, (int) $width, (int) $height);
    }

    /**
     * @param array{int, int} $size width and height
     */
    public static function fileOf(array $size): string
    {
        return \implode('x', $size);
    }

    public function file(): string
    {
        return self::fileOf([$this->width, $this->height]);
    }

    public function isOf(Uuid $imageId): bool
    {
        return $this->imageId === $imageId->value;
    }

    public function name(): string
    {
        return "copy {$this->version} of image {$this->imageId}";
    }
}
