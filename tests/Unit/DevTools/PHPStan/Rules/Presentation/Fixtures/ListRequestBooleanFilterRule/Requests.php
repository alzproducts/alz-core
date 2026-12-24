<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\DTOs;

use Spatie\LaravelData\Attributes\Validation\BooleanType;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\StringType;

final class ListPlantedRequestDTO
{
    public function __construct(
        #[Nullable, BooleanType]
        public readonly ?bool $is_active = null,
        #[Nullable]
        #[BooleanType]
        public readonly bool $include_inactive = false,
        #[BooleanType]
        public readonly ?bool $has_image = null,
        public readonly ?bool $featured = null,
        #[Nullable, StringType]
        public readonly ?string $is_on_sale = null,
        #[Nullable, StringType]
        public readonly ?string $sku = null,
    ) {}
}

final class UpdatePlantedRequestDTO
{
    public function __construct(
        #[BooleanType]
        public readonly bool $force = false,
    ) {}
}
