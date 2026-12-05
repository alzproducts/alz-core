<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\DTOs;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\Validation\BooleanType;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;

final class LeadConversionRequestDTO extends Data
{
    public function __construct(
        #[Required, Uuid, MapInputName('id')]
        public readonly string $submissionId,
        #[Required, BooleanType, MapInputName('is_potential_quote')]
        public readonly bool $isPotentialQuote,
    ) {}
}
