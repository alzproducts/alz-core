<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\Enums;

use App\Domain\CustomerService\ValueObjects\Tag;
use App\Domain\Exceptions\Data\InvalidEnumValueException;

enum ContactReason: string
{
    case ProductInformation = 'product_information';
    case CheckoutPayment = 'checkout_payment';
    case QuotationRequest = 'quotation_request';
    case MyOrderDelivery = 'my_order_delivery';
    case MyOrderReturns = 'my_order_returns';
    case MyOrderTechnicalSupport = 'my_order_technical_support';
    case MyOrderOtherQuery = 'my_order_other_query';
    case Marketing = 'marketing';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::ProductInformation => 'Product Information',
            self::CheckoutPayment => 'Checkout/Payment',
            self::QuotationRequest => 'Quotation Request',
            self::MyOrderDelivery => 'My Order - Delivery',
            self::MyOrderReturns => 'My Order - Returns',
            self::MyOrderTechnicalSupport => 'My Order - Technical Support',
            self::MyOrderOtherQuery => 'My Order - Other Query',
            self::Marketing => 'Marketing',
            self::Other => 'Other',
        };
    }

    public function isOrderRelated(): bool
    {
        return match ($this) {
            self::MyOrderDelivery,
            self::MyOrderReturns,
            self::MyOrderTechnicalSupport,
            self::MyOrderOtherQuery => true,
            self::ProductInformation,
            self::CheckoutPayment,
            self::QuotationRequest,
            self::Marketing,
            self::Other => false,
        };
    }

    /**
     * @throws InvalidEnumValueException
     */
    public static function fromLabel(string $label): self
    {
        foreach (self::cases() as $case) {
            if ($case->label() === $label) {
                return $case;
            }
        }

        throw InvalidEnumValueException::unknownLabel(self::class, $label);
    }

    public function toTag(): Tag
    {
        $tagName = match ($this) {
            self::ProductInformation => 'product-enquiry',
            self::CheckoutPayment => 'checkout-payment',
            self::QuotationRequest => 'quote-request',
            self::MyOrderDelivery => 'order-delivery',
            self::MyOrderReturns => 'order-returns',
            self::MyOrderTechnicalSupport => 'order-support',
            self::MyOrderOtherQuery => 'order-query',
            self::Marketing => 'marketing',
            self::Other => 'general-enquiry',
        };

        return Tag::fromName($tagName);
    }
}
