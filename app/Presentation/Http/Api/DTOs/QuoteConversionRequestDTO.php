<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\DTOs;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\Validation\BeforeOrEqual;
use Spatie\LaravelData\Attributes\Validation\Date;
use Spatie\LaravelData\Attributes\Validation\GreaterThan;
use Spatie\LaravelData\Attributes\Validation\Numeric;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;

final class QuoteConversionRequestDTO extends Data
{
    public function __construct(
        #[Required, Uuid, MapInputName('submission_id')]
        public readonly string $submissionId,
        #[Required, Numeric, GreaterThan(0), MapInputName('value')]
        public readonly float $netValueGbp,
        #[Required, StringType, Date, BeforeOrEqual('now'), MapInputName('converted_at')]
        public readonly string $convertedAt,
    ) {}
}
