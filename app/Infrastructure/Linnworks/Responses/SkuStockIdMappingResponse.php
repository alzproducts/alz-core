<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Responses;

use App\Infrastructure\Linnworks\Support\PascalCaseMapper;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;

#[MapInputName(PascalCaseMapper::class)]
final class SkuStockIdMappingResponse extends Data
{
    public function __construct(
        public readonly string $stockItemId,
        #[MapInputName('SKU')]
        public readonly string $sku,
    ) {}
}
