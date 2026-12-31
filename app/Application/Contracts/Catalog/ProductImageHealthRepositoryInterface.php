<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\DTOs\LiveProductImageDTO;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\Uuid;

interface ProductImageHealthRepositoryInterface
{
    /**
     * Every image that its product still lists and that was not removed.
     *
     * @return list<Uuid>
     *
     * @throws DatabaseExceptionInterface
     */
    public function liveImageIds(): array;

    /**
     * @return LiveProductImageDTO|null Null when the image is not live any more
     *
     * @throws DatabaseExceptionInterface
     */
    public function liveImage(Uuid $imageId): ?LiveProductImageDTO;

    /**
     * Keeps the size for the next check, unless the image has another ShopWired ID by now.
     *
     * @throws DatabaseExceptionInterface
     */
    public function recordFileSize(Uuid $imageId, int $shopwiredImageId, int $fileSize): void;
}
