<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Responses;

use App\Domain\Catalog\Order\Enums\PreOrderStatus;
use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Catalog\Order\ValueObjects\OrderAdminComment;
use App\Domain\Catalog\Order\ValueObjects\OrderDiscount;
use App\Domain\Catalog\Order\ValueObjects\OrderProduct;
use App\Domain\Catalog\Order\ValueObjects\OrderRefund;
use App\Domain\Catalog\Order\ValueObjects\RawPaymentMethod;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Infrastructure\Contracts\DomainConvertibleInterface;
use DateMalformedStringException;
use DateTimeImmutable;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * @see https://shopwired.readme.io/reference/listorders
 */
#[MapInputName(SnakeCaseMapper::class)]
final class OrderResponse extends Data implements DomainConvertibleInterface
{
    /**
     * @param list<OrderShippingResponse> $shipping
     * @param list<OrderDiscountResponse>|null $discounts
     * @param list<OrderFeeResponse> $fees
     * @param list<OrderRefundResponse>|null $refunds
     * @param list<OrderPartialPaymentResponse> $partialPayments
     * @param list<OrderAdminCommentResponse>|null $adminComments
     * @param list<OrderFileArchiveResponse> $fileArchives
     * @param list<OrderProductResponse>|null $products
     * @param array<string, mixed>|null $customFields
     */
    public function __construct(
        public readonly int $id,
        public readonly int $reference,
        public readonly string $created,
        public readonly bool $archived,
        public readonly bool $anonymized,
        public readonly bool $preOrder,
        public readonly string $paymentMethod,
        public readonly float $total,
        public readonly float $subTotal,
        public readonly float $shippingTotal,
        public readonly float $originalShippingTotal,
        public readonly float $partialPaymentTotal,
        public readonly bool $marketing,
        public readonly ?string $comments,
        public readonly ?string $trackingUrl,
        public readonly int $referrerId,
        public readonly float $earnedRewardPoints,
        public readonly bool $lineItemVatCalculation,
        public readonly OrderStatusResponse $status,
        public readonly OrderAddressResponse $billingAddress,
        public readonly OrderAddressResponse $shippingAddress,
        public readonly OrderCustomerResponse $customer,
        public readonly ?OrderTaxResponse $tax = null,
        #[DataCollectionOf(OrderShippingResponse::class)]
        public readonly array $shipping = [],
        #[DataCollectionOf(OrderDiscountResponse::class)]
        public readonly ?array $discounts = null,
        #[DataCollectionOf(OrderFeeResponse::class)]
        public readonly array $fees = [],
        #[DataCollectionOf(OrderRefundResponse::class)]
        public readonly ?array $refunds = null,
        #[DataCollectionOf(OrderPartialPaymentResponse::class)]
        public readonly array $partialPayments = [],
        #[DataCollectionOf(OrderAdminCommentResponse::class)]
        public readonly ?array $adminComments = null,
        #[DataCollectionOf(OrderFileArchiveResponse::class)]
        public readonly array $fileArchives = [],
        public readonly ?string $invoiceUrl = null,
        public readonly ?string $packageWeight = null,
        public readonly ?string $deliveryDate = null,
        public readonly ?string $customerSource = null,
        public readonly ?string $transactionId = null,
        #[DataCollectionOf(OrderProductResponse::class)]
        public readonly ?array $products = null,
        public readonly ?array $customFields = null,
    ) {}

    public function getFirstShipping(): ?OrderShippingResponse
    {
        return $this->shipping[0] ?? null;
    }

    /**
     * @throws InvalidApiResponseException
     */
    public function toDomain(): Order
    {
        try {
            $orderPlacedAt = new DateTimeImmutable($this->created);
        } catch (DateMalformedStringException $e) {
            throw new InvalidApiResponseException(
                'ShopWired',
                "Invalid order created timestamp: {$this->created}",
                $e,
            );
        }

        $rawPaymentMethod = $this->parseRawPaymentMethod();

        $products = $this->products !== null
            ? \array_map(
                fn(OrderProductResponse $p): OrderProduct => $p->toDomain($this->id),
                $this->products,
            )
            : null;

        return new Order(
            id: $this->id,
            reference: $this->reference,
            orderPlacedAt: $orderPlacedAt,
            totalGross: $this->total,
            subTotalNet: $this->subTotal,
            shippingTotalNet: $this->shippingTotal,
            originalShippingTotalNet: $this->originalShippingTotal,
            paymentMethod: $rawPaymentMethod->toPaymentMethod(),
            comments: $this->comments ?? '',
            marketing: $this->marketing,
            hasVatRelief: $this->hasVatRelief(),
            isArchived: $this->archived,
            isAnonymized: $this->anonymized,
            lineItemVatCalculation: $this->lineItemVatCalculation,
            status: $this->status->toDomain(),
            customer: $this->customer->toDomain(),
            shipping: $this->getFirstShipping()?->toDomain(),
            billingAddress: $this->billingAddress->toDomain(),
            shippingAddress: $this->shippingAddress->toDomain(),
            preOrderStatus: $this->derivePreOrderStatus($products),
            taxValue: $this->tax?->value,
            trackingUrl: $this->trackingUrl !== '' ? $this->trackingUrl : null,
            invoiceUrl: $this->invoiceUrl !== '' ? $this->invoiceUrl : null,
            transactionId: $this->transactionId,
            deliveryDate: $this->parseDeliveryDate(),
            discounts: $this->discounts !== null
                ? \array_map(static fn(OrderDiscountResponse $d): OrderDiscount => $d->toDomain(), $this->discounts)
                : null,
            refunds: $this->refunds !== null
                ? \array_map(static fn(OrderRefundResponse $r): OrderRefund => $r->toDomain(), $this->refunds)
                : null,
            adminComments: $this->adminComments !== null
                ? \array_map(static fn(OrderAdminCommentResponse $c): OrderAdminComment => $c->toDomain(), $this->adminComments)
                : null,
            products: $products,
            customFields: $this->customFields,
            customerReferenceNumber: Order::extractCustomerReferenceNumber($this->comments ?? ''),
            rawPaymentMethod: $rawPaymentMethod,
        );
    }

    /**
     * @throws InvalidApiResponseException
     */
    private function parseRawPaymentMethod(): RawPaymentMethod
    {
        return RawPaymentMethod::tryFrom($this->paymentMethod)
            ?? throw new InvalidApiResponseException('ShopWired', "Unknown payment method: {$this->paymentMethod}");
    }

    private function hasVatRelief(): bool
    {
        if ($this->comments === null || $this->comments === '') {
            return false;
        }

        $comments = \mb_strtolower($this->comments);

        return \str_contains($comments, 'vat relief') || \str_contains($comments, 'vat-relief');
    }

    private function parseDeliveryDate(): ?DateTimeImmutable
    {
        if ($this->deliveryDate === null || $this->deliveryDate === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($this->deliveryDate);
        } catch (DateMalformedStringException) {
            return null;
        }
    }

    /**
     * @param array<int, OrderProduct>|null $products
     */
    private function derivePreOrderStatus(?array $products): PreOrderStatus
    {
        if ($products === null || $products === []) {
            return $this->preOrder ? PreOrderStatus::Full : PreOrderStatus::None;
        }

        $preorderCount = 0;
        foreach ($products as $product) {
            if ($product->isPreorder) {
                $preorderCount++;
            }
        }

        if ($preorderCount === 0) {
            return PreOrderStatus::None;
        }

        return $preorderCount === \count($products)
            ? PreOrderStatus::Full
            : PreOrderStatus::Partial;
    }
}
