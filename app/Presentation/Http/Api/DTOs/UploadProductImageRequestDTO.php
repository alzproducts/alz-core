<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\DTOs;

use App\Application\Catalog\Commands\UploadProductImageCommand;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Attributes\Validation\File;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

final class UploadProductImageRequestDTO extends Data
{
    public function __construct(
        #[Required, File]
        public readonly UploadedFile $image,
        #[Nullable, StringType, Max(255)]
        public readonly ?string $alt_text = null,
    ) {}

    public function toCommand(IntId $productId, ?Uuid $replacesImageId): UploadProductImageCommand
    {
        return new UploadProductImageCommand(
            productId: $productId,
            replacesImageId: $replacesImageId,
            contents: $this->image->getContent(),
            altText: $this->alt_text,
        );
    }
}
