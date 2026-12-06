<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Enums;

/**
 * @see https://shopwired.readme.io/reference/webhooks
 */
enum WebhookSubjectType: string
{
    case Order = 'order';
    case OrderRefund = 'order_refund';
    case Product = 'product';
    case Customer = 'customer';
    case Category = 'category';
    case Brand = 'brand';
    case Tag = 'tag';
    case Batch = 'batch';
}
