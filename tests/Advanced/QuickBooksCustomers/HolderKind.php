<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksCustomers;

/**
 * Who has a name in a QuickBooks company. Customers and suppliers share one list of names.
 */
enum HolderKind
{
    case ActiveCustomer;

    case InactiveCustomer;

    case Supplier;

    public function isCustomer(): bool
    {
        return $this !== self::Supplier;
    }
}
