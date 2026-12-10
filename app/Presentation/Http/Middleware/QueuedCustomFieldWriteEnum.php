<?php

declare(strict_types=1);

namespace App\Presentation\Http\Middleware;

use App\Application\Shopwired\UseCases\SetProductFreeDeliveryUseCase;
use App\Domain\Catalog\Product\Enums\SaleCustomField;
use Illuminate\Http\Request;

/**
 * A Staff-tier product route that writes custom fields through a queued sync rather than
 * naming them in the body, keyed by the request part that triggers the write.
 */
enum QueuedCustomFieldWriteEnum: string
{
    case FreeDelivery = 'free_delivery';
    case SaleSettings = 'sale_settings';

    /**
     * @return list<string> The product custom-field names this request will write
     */
    public function fieldNames(Request $request): array
    {
        return match ($this) {
            self::FreeDelivery => [SetProductFreeDeliveryUseCase::CUSTOM_FIELD_NAME],
            // `has` is true for an explicit null too: any sale_settings key reaches the sale write path.
            self::SaleSettings => $request->has('sale_settings')
                ? \array_column(SaleCustomField::cases(), 'value')
                : [],
        };
    }
}
