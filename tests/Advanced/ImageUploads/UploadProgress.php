<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageUploads;

use App\Application\Catalog\DTOs\ProductImageUploadAttemptDTO;
use App\Application\Catalog\DTOs\ProductImageUploadDTO;

/**
 * The saved progress of one image's upload: an attempt until the new ID is saved, an upload to finish after that.
 */
final readonly class UploadProgress
{
    public function __construct(
        public ProductImageUploadAttemptDTO $attempt,
        public int $attemptedAt,
        public int $order,
        public ?ProductImageUploadDTO $upload = null,
    ) {}

    public function withUpload(ProductImageUploadDTO $upload): self
    {
        return new self($this->attempt, $this->attemptedAt, $this->order, $upload);
    }
}
