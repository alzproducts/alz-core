<?php

declare(strict_types=1);

namespace App\Domain\CustomerService\Enums;

enum Mailbox: string
{
    case Support = 'support';
    case PurchaseOrders = 'purchase_orders';
    case SuppliersPurchasing = 'suppliers_purchasing';
    case Accounts = 'accounts';

    public function label(): string
    {
        return match ($this) {
            self::Support => 'Support',
            self::PurchaseOrders => 'Purchase Orders',
            self::SuppliersPurchasing => 'Suppliers & Purchasing',
            self::Accounts => 'Accounts',
        };
    }
}
