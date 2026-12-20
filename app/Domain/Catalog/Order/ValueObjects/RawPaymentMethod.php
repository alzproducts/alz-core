<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\ValueObjects;

enum RawPaymentMethod: string
{
    case AdminOrder = 'Admin Order';
    case PayPal = 'PayPal';
    case Credit = 'Credit';
    case Offline = 'Offline';
    case OpayoHosted = 'Opayo Hosted';
    case OpayoDirect = 'Opayo Direct';
    case OpayoForm = 'Opayo Form';
    case SagepayDirect = 'Sagepay Direct';
    case SagepayForm = 'Sagepay Form';
    case SagepayHosted = 'Sagepay Hosted';
    case ShopWiredPayments = 'ShopWired Payments';
    case EBay = 'eBay';

    public function toPaymentMethod(): PaymentMethod
    {
        return match ($this) {
            self::AdminOrder => PaymentMethod::Admin,
            self::PayPal => PaymentMethod::PayPal,
            self::Credit => PaymentMethod::Credit,
            self::Offline => PaymentMethod::Unknown,
            self::OpayoHosted => PaymentMethod::Card,
            self::OpayoDirect => PaymentMethod::Card,
            self::OpayoForm => PaymentMethod::Card,
            self::SagepayDirect => PaymentMethod::Card,
            self::SagepayForm => PaymentMethod::Card,
            self::SagepayHosted => PaymentMethod::Card,
            self::ShopWiredPayments => PaymentMethod::Card,
            self::EBay => PaymentMethod::Unknown,
        };
    }

    public function paymentType(): PaymentType
    {
        return match ($this) {
            self::AdminOrder,
            self::Offline,
            self::Credit => PaymentType::Account,
            self::PayPal,
            self::OpayoHosted,
            self::OpayoDirect,
            self::OpayoForm,
            self::SagepayDirect,
            self::SagepayForm,
            self::SagepayHosted,
            self::ShopWiredPayments,
            self::EBay => PaymentType::Checkout,
        };
    }
}
