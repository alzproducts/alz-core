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
            self::SaleSettings => self::writesSale($request)
                ? \array_column(SaleCustomField::cases(), 'value')
                : [],
        };
    }

    /**
     * True when the request saves sale settings or sets or clears a sale price: the sale
     * reconciliation that follows adds or removes the product from sale, writing every sale field.
     * Checks both key spellings, so the role check holds whichever one the pricing DTOs read.
     */
    private static function writesSale(Request $request): bool
    {
        if ($request->input('sale_settings') !== null || $request->input('saleSettings') !== null) {
            return true;
        }

        $skuUpdates = $request->input('sku_updates', $request->input('skuUpdates'));

        return \is_array($skuUpdates) && \array_any(
            $skuUpdates,
            static fn(mixed $update): bool => \is_array($update)
                && (\array_key_exists('sale_price', $update) || \array_key_exists('salePrice', $update)),
        );
    }
}
