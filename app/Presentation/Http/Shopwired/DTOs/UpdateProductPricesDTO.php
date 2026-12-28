<?php

declare(strict_types=1);

namespace App\Presentation\Http\Shopwired\DTOs;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Spatie\LaravelData\Support\Validation\ValidationContext;

#[MapInputName(SnakeCaseMapper::class)]
final class UpdateProductPricesDTO extends Data
{
    /**
     * @param DataCollection<int, SkuPriceUpdateDTO> $skuUpdates
     */
    public function __construct(
        public readonly DataCollection $skuUpdates,
        public readonly ?SaleSettingsDTO $saleSettings,
    ) {}

    /**
     * @return array<string, list<string>>
     */
    public static function rules(ValidationContext $context): array
    {
        $saleSettings = \is_array($context->payload) ? ($context->payload['sale_settings'] ?? null) : null;

        return [
            'sku_updates' => [self::canStandAlone($saleSettings) ? 'present' : 'required', 'array', 'max:100'],
        ];
    }

    /**
     * Removal settings cannot: a sale ends by clearing its sale prices.
     */
    private static function canStandAlone(mixed $saleSettings): bool
    {
        return \is_array($saleSettings) && ($saleSettings['removal_reason'] ?? null) === null;
    }
}
