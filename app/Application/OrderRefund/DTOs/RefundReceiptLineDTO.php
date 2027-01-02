<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\DTOs;

use App\Domain\OrderRefund\ValueObjects\PenceAmount;

final readonly class RefundReceiptLineDTO
{
    /**
     * @param string|null $itemId null for the shipping line
     * @param non-empty-string $taxCodeId
     */
    public function __construct(
        public ?string $itemId,
        public string $description,
        public PenceAmount $gross,
        public PenceAmount $vat,
        public string $taxCodeId,
    ) {}
}
