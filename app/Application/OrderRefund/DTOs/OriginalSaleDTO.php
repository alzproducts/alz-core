<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\DTOs;

/**
 * What a refund receipt copies from the order's QuickBooks sales receipt.
 */
final readonly class OriginalSaleDTO
{
    /**
     * @param non-empty-string $customerId
     * @param non-empty-string|null $paymentMethodId
     * @param non-empty-string|null $depositAccountId
     * @param non-empty-string|null $departmentId
     * @param non-empty-string|null $shippingTaxCodeId
     * @param array<array-key, non-empty-string> $taxCodeIds by item ID
     */
    public function __construct(
        public string $customerId,
        public ?string $paymentMethodId,
        public ?string $depositAccountId,
        public ?string $departmentId,
        public string $deliveryCountry,
        public ?string $shippingTaxCodeId,
        private array $taxCodeIds,
    ) {}

    /**
     * @return non-empty-string|null
     */
    public function taxCodeOf(string $itemId): ?string
    {
        return $this->taxCodeIds[$itemId] ?? null;
    }
}
