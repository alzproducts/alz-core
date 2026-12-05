<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Responses;

use App\Infrastructure\Linnworks\Support\PascalCaseMapper;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;

#[MapInputName(PascalCaseMapper::class)]
final class OrderGeneralInfoResponse extends Data
{
    public function __construct(
        public readonly string $referenceNum,
        public readonly string $externalReferenceNum,
        public readonly int $status,
        public readonly ?bool $isCancelled,
        public readonly string $source,
        public readonly string $subSource,
        public readonly ?string $secondaryReference = null,
        public readonly ?bool $holdOrCancel = null,
        public readonly ?bool $isParked = null,
        public readonly ?string $location = null,
        public readonly ?int $marker = null,
        public readonly ?string $despatchByDate = null,
        public readonly ?string $receivedDate = null,
    ) {}
}
