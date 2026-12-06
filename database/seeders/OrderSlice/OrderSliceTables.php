<?php

declare(strict_types=1);

namespace Database\Seeders\OrderSlice;

final class OrderSliceTables
{
    public const string ORDERS = 'shopwired.orders';

    public const string ORDER_PRODUCTS = 'shopwired.order_products';

    public const string ORDER_REFUNDS = 'shopwired.order_refunds';

    public const string ORDER_PRODUCT_EXTRA_DATA = 'shopwired.order_product_extra_data';

    public const string ORDER_DISCOUNTS = 'shopwired.order_discounts';

    public const string ORDER_ADMIN_COMMENTS = 'shopwired.order_admin_comments';

    public const array SEEDED = [
        self::ORDERS,
        self::ORDER_PRODUCTS,
        self::ORDER_REFUNDS,
        self::ORDER_PRODUCT_EXTRA_DATA,
    ];

    public const array TRUNCATE_ONLY = [
        self::ORDER_DISCOUNTS,
        self::ORDER_ADMIN_COMMENTS,
    ];

    public const array ALL = [...self::SEEDED, ...self::TRUNCATE_ONLY];
}
