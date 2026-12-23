<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\DTOs\ProductImageFileDetailsDTO;
use App\Domain\Exceptions\ValidationFailedException;

interface ProductImageFileInspectorInterface
{
    /**
     * Decodes the whole file, so a truncated one is refused.
     *
     * @throws ValidationFailedException When the file is not a JPEG or PNG, or does not decode
     */
    public function inspect(string $contents): ProductImageFileDetailsDTO;
}
