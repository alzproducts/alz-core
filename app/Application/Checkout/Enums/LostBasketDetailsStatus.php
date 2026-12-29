<?php

declare(strict_types=1);

namespace App\Application\Checkout\Enums;

enum LostBasketDetailsStatus: string
{
    /** One basket fits the order and holds a detail the order lacks. */
    case Found = 'found';

    /** No basket fits the order, or the one that does holds nothing the order lacks. */
    case None = 'none';

    /** The basket holds a detail the order lacks, but also fits another order. */
    case Unsure = 'unsure';

    case OrderNotReceived = 'order_not_received';
}
