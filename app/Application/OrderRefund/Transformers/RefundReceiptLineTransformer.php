<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\Transformers;

use App\Application\OrderRefund\DTOs\LinnworksRefundLineDTO;
use App\Application\OrderRefund\DTOs\OriginalSaleDTO;
use App\Application\OrderRefund\DTOs\RefundOrderRatesDTO;
use App\Application\OrderRefund\DTOs\RefundReceiptLineDTO;
use App\Application\QuickBooks\Mappings\DTOs\ResolvedMappingRefsDTO;
use App\Application\QuickBooks\OrderSync\Results\ItemLookupResult;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use App\Domain\QuickBooks\OrderSync\Enums\SupportedVatRate;
use App\Domain\QuickBooks\OrderSync\Enums\TaxKey;

/**
 * VAT comes from the Linnworks rate, or from the line's tax code on the original QuickBooks sale when Linnworks has none.
 */
final readonly class RefundReceiptLineTransformer
{
    private const string SHIPPING_DESCRIPTION = 'Shipping refund';

    public function __construct(
        private RefundOrderRatesDTO $rates,
        private ItemLookupResult $items,
        private OriginalSaleDTO $sale,
        private ResolvedMappingRefsDTO $refs,
    ) {}

    /**
     * @throws ValidationFailedException
     */
    public function transform(LinnworksRefundLineDTO $line): RefundReceiptLineDTO
    {
        return $line->isShipping ? $this->shipping($line->amount) : $this->goods($line);
    }

    /**
     * @throws ValidationFailedException
     */
    private function shipping(PenceAmount $gross): RefundReceiptLineDTO
    {
        $rate = $this->rates->shippingVatRate;
        $taxCodeId = $rate === null
            ? $this->sale->shippingTaxCodeId
            : $this->refs->tax(TaxKey::forShipping($rate, $this->sale->deliveryCountry));

        return $this->line(null, self::SHIPPING_DESCRIPTION, $gross, $taxCodeId);
    }

    /**
     * @throws ValidationFailedException
     */
    private function goods(LinnworksRefundLineDTO $line): RefundReceiptLineDTO
    {
        $item = $this->rates->item($line->orderItemId)
            ?? throw new ValidationFailedException('A refund line in Linnworks names no order line, so its product and VAT are unknown.');
        $itemId = $this->items->itemIdFor($item->sku)
            ?? throw new ValidationFailedException("QuickBooks has no product {$item->sku->value}.");
        $taxCodeId = $item->vatRate === null
            ? $this->sale->taxCodeOf($itemId)
            : $this->refs->tax(TaxKey::forGoods($item->vatRate, $this->sale->deliveryCountry));

        return $this->line($itemId, $item->title, $line->amount, $taxCodeId);
    }

    /**
     * @throws ValidationFailedException
     */
    private function line(?string $itemId, string $description, PenceAmount $gross, ?string $taxCodeId): RefundReceiptLineDTO
    {
        $rate = $this->rateOf($taxCodeId);
        if ($rate === null || $taxCodeId === null || $taxCodeId === '') {
            throw new ValidationFailedException("The VAT on \"{$description}\" is unknown: neither Linnworks nor the QuickBooks sale has a usable rate.");
        }

        return new RefundReceiptLineDTO($itemId, $description, $gross, $gross->vatIncluded($rate->value), $taxCodeId);
    }

    private function rateOf(?string $taxCodeId): ?SupportedVatRate
    {
        return $taxCodeId === null
            ? null
            : \array_find(TaxKey::cases(), fn(TaxKey $key): bool => $this->refs->tax($key) === $taxCodeId)?->vatRate();
    }
}
