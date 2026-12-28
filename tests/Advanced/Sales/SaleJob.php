<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

enum SaleJob
{
    case Reconcile;

    case AddToSale;

    case RemoveFromSale;
}
