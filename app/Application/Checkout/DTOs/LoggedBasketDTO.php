<?php

declare(strict_types=1);

namespace App\Application\Checkout\DTOs;

use DateTimeImmutable;

/**
 * The basket logged last before an order was placed, from the order's IP address and for its exact total.
 */
final readonly class LoggedBasketDTO
{
    public function __construct(
        public ?string $giftNote,
        public ?DateTimeImmutable $deliveryDate,
        public VatReliefDeclarationDTO $vatRelief,
        public bool $fitsAnotherOrder,
    ) {}
}
