<?php

declare(strict_types=1);

namespace App\Application\Checkout\DTOs;

/**
 * What a stored ShopWired order kept of its checkout details, and the logged basket that fits it.
 */
final readonly class OrderCheckoutRecordDTO
{
    /**
     * @param bool $fitsOnTotalOnly No basket fits, but one from another IP address has the order's total
     */
    public function __construct(
        public string $comments,
        public bool $hasDeliveryDate,
        public ?LoggedBasketDTO $basket,
        public bool $fitsOnTotalOnly,
    ) {}
}
