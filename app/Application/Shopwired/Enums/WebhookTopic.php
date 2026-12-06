<?php

declare(strict_types=1);

namespace App\Application\Shopwired\Enums;

enum WebhookTopic: string
{
    case ProductCreated = 'product.created';
    case ProductUpdated = 'product.updated';
    case ProductStockChanged = 'product.stock_changed';
    case ProductDeleted = 'product.deleted';
    case OrderCreated = 'order.created';
    case OrderUpdated = 'order.updated';
    case OrderFinalized = 'order.finalized';
    case OrderStatusChanged = 'order.status_changed';
    case OrderRefundCreated = 'order.refund.created';
    case OrderRefundDeleted = 'order.refund.deleted';
    case OrderDeleted = 'order.deleted';
    case CustomerCreated = 'customer.created';
    case CustomerUpdated = 'customer.updated';
    case CustomerDeleted = 'customer.deleted';
    case CategoryCreated = 'category.created';
    case CategoryUpdated = 'category.updated';
    case CategoryDeleted = 'category.deleted';
    case BrandCreated = 'brand.created';
    case BrandUpdated = 'brand.updated';
    case BrandDeleted = 'brand.deleted';
}
