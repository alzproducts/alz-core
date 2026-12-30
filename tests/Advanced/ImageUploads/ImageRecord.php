<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageUploads;

use App\Domain\ValueObjects\Uuid;

/**
 * An image's own row.
 */
final class ImageRecord
{
    /** The latest shop copy, null before staff upload one. */
    public private(set) ?ShopCopy $copy = null;

    public private(set) ?int $liveVersion = null;

    public private(set) ?int $shopwiredImageId;

    public private(set) ?string $failureReason = null;

    /**
     * @param int|null $firstShopwiredImageId its picture in the shop before any upload, null for a new image
     */
    public function __construct(
        public readonly Uuid $imageId,
        public readonly ?int $firstShopwiredImageId,
    ) {
        $this->shopwiredImageId = $firstShopwiredImageId;
    }

    /**
     * @param array{int, int} $size width and height
     */
    public function giveNewCopy(array $size): void
    {
        $this->copy = new ShopCopy($this->imageId->value, ($this->copy->version ?? 0) + 1, ...$size);
        $this->failureReason = null;
    }

    public function showAs(int $shopwiredImageId): void
    {
        $this->shopwiredImageId = $shopwiredImageId;
    }

    public function goLive(int $version): void
    {
        $this->liveVersion = $version;
        $this->failureReason = null;
    }

    public function fail(string $reason): void
    {
        $this->failureReason = $reason;
    }

    public function waitingCopy(): ?ShopCopy
    {
        return $this->copy?->version === $this->liveVersion ? null : $this->copy;
    }
}
