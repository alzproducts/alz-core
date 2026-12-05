<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\ValueObjects;

use App\Domain\Catalog\Order\Enums\PreOrderStatus;
use DateTimeImmutable;
use Webmozart\Assert\Assert;

final readonly class Order
{
    public const string COMMENT_DELIM_OLD = ':-';

    public const string COMMENT_DELIM_NEW = '*>';

    public const int CUSTOMER_REFERENCE_MAX_LENGTH = 255;

    private const string CUSTOMER_REFERENCE_KEYWORD = 'reference ';

    /**
     * @param array<int, OrderProduct>|null $products
     * @param array<int, OrderDiscount>|null $discounts
     * @param array<int, OrderRefund>|null $refunds
     * @param array<int, OrderAdminComment>|null $adminComments
     * @param array<string, mixed>|null $customFields
     */
    public function __construct(
        public int $id,
        public int $reference,
        public DateTimeImmutable $orderPlacedAt,
        public float $totalGross,
        public float $subTotalNet,
        public float $shippingTotalNet,
        public float $originalShippingTotalNet,
        public PaymentMethod $paymentMethod,
        public string $comments,
        public bool $marketing,
        public bool $hasVatRelief,
        public bool $isArchived,
        public bool $isAnonymized,
        public bool $lineItemVatCalculation,
        public OrderStatus $status,
        public OrderCustomer $customer,
        public ?OrderShipping $shipping,
        public OrderAddress $billingAddress,
        public OrderAddress $shippingAddress,
        public PreOrderStatus $preOrderStatus,
        public ?float $taxValue = null,
        public ?string $trackingUrl = null,
        public ?string $invoiceUrl = null,
        public ?string $transactionId = null,
        public ?DateTimeImmutable $deliveryDate = null,
        public ?array $discounts = null,
        public ?array $refunds = null,
        public ?array $adminComments = null,
        public ?array $products = null,
        public ?array $customFields = null,
        public ?string $customerReferenceNumber = null,
        public ?RawPaymentMethod $rawPaymentMethod = null,
    ) {
        Assert::greaterThan($id, 0, 'Order ID must be positive');
        Assert::greaterThan($reference, 0, 'Order reference must be positive');
        Assert::greaterThanEq($totalGross, 0, 'Order total cannot be negative');
        Assert::greaterThanEq($subTotalNet, 0, 'Order sub-total cannot be negative');
        Assert::greaterThanEq($shippingTotalNet, 0, 'Order shipping total cannot be negative');
        Assert::greaterThanEq($originalShippingTotalNet, 0, 'Order original shipping total cannot be negative');
    }

    public function productsLoaded(): bool
    {
        return $this->products !== null;
    }

    public function hasDiscounts(): bool
    {
        return $this->discounts !== null && $this->discounts !== [];
    }

    public function totalDiscountValue(): float
    {
        if ($this->discounts === null) {
            return 0.0;
        }

        return \array_reduce(
            $this->discounts,
            static fn(float $carry, OrderDiscount $discount): float => $carry + $discount->value,
            0.0,
        );
    }

    public function hasRefunds(): bool
    {
        return $this->refunds !== null && $this->refunds !== [];
    }

    public function totalRefundValue(): float
    {
        if ($this->refunds === null) {
            return 0.0;
        }

        return \array_reduce(
            $this->refunds,
            static fn(float $carry, OrderRefund $refund): float => $carry + $refund->value,
            0.0,
        );
    }

    public function hasAdminComments(): bool
    {
        return $this->adminComments !== null && $this->adminComments !== [];
    }

    public static function extractCustomerReferenceNumber(string $comments): ?string
    {
        if ($comments === '' || self::isStructuredComment($comments)) {
            return null;
        }

        $keywordPos = \mb_stripos($comments, self::CUSTOMER_REFERENCE_KEYWORD);
        if ($keywordPos === false) {
            return null;
        }

        return self::extractReferenceAfterKeyword($comments, $keywordPos);
    }

    private static function isStructuredComment(string $comments): bool
    {
        return \str_contains($comments, self::COMMENT_DELIM_OLD)
            || \str_contains($comments, self::COMMENT_DELIM_NEW);
    }

    private static function extractReferenceAfterKeyword(string $comments, int $keywordPos): ?string
    {
        $afterReference = \mb_substr($comments, $keywordPos + \mb_strlen(self::CUSTOMER_REFERENCE_KEYWORD));
        $newlinePos = \mb_strpos($afterReference, "\n");
        $reference = $newlinePos !== false
            ? \mb_substr($afterReference, 0, $newlinePos)
            : $afterReference;

        $reference = \mb_trim($reference);

        if ($reference === '') {
            return null;
        }

        return \mb_substr($reference, 0, self::CUSTOMER_REFERENCE_MAX_LENGTH);
    }
}
