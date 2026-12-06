<?php

declare(strict_types=1);

namespace App\Presentation\Http\Shopwired\DTOs;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class UpdateProductPricesDTO extends Data
{
    /**
     * @param DataCollection<int, SkuPriceUpdateDTO> $skuUpdates
     */
    public function __construct(
        #[Min(1), Max(100)]
        public readonly DataCollection $skuUpdates,
        public readonly ?SaleSettingsDTO $saleSettings,
    ) {}
}
