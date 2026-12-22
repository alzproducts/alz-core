<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\ValueObjects;

/**
 * Whether an order was paid through the checkout. Account covers every other order, however the customer later pays:
 * ShopWired gives no field that tells an on-account order from a quote paid in advance by bank transfer.
 */
enum PaymentType: string
{
    case Checkout = 'CHECKOUT';
    case Account = 'ACCOUNT';
}
