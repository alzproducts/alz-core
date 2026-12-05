<?php

declare(strict_types=1);

namespace App\Infrastructure\Mixpanel\DTOs;

use App\Domain\Catalog\Order\Enums\PreOrderStatus;
use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Catalog\Order\ValueObjects\OrderAnalyticsHash;
use App\Domain\Catalog\Order\ValueObjects\OrderProduct;
use App\Infrastructure\Mixpanel\Normalizers\PaymentMethodNormaliser;
use Webmozart\Assert\Assert;

final readonly class MixpanelCheckoutCompletedDTO
{
    private const string EVENT_NAME = 'Checkout Completed';
    private const string INSERT_ID_PREFIX = 'CC';
    private const string SOURCE = 'backend-sync';
    private const string CURRENCY = 'GBP';

    /**
     * @var list<string>
     */
    private const array UK_COUNTRIES = [
        'United Kingdom',
        'Jersey',
        'Isle of Man',
        'Guernsey',
        'Isle of Wight',
    ];

    /**
     * @param array<int, array{sku: string, name: string, price: float, quantity: int, total: float, position: int}> $cart
     */
    public function __construct(
        public string $insertId,
        public string $userId,
        public int $timestamp,
        public string $orderIdHashed,
        public float $totalIncVat,
        public float $subTotalExclShipping,
        public ?float $vat,
        public float $shippingTotal,
        public float $totalExclVat,
        public string $paymentMethod,
        public bool $isPreOrder,
        public bool $isBusinessUser,
        public string $shippingCountry,
        public string $billingCountry,
        public bool $hasUkShipping,
        public int $itemCount,
        public int $totalQuantity,
        public array $cart,
    ) {
        Assert::notEmpty($insertId, 'Insert ID cannot be empty');
        Assert::lessThanEq(\mb_strlen($insertId), 36, 'Insert ID must be ≤36 characters');
        Assert::notEmpty($userId, 'User ID cannot be empty');
        Assert::greaterThan($timestamp, 0, 'Timestamp must be positive Unix time');
        Assert::notEmpty($orderIdHashed, 'Order ID hash cannot be empty');
        Assert::length($orderIdHashed, 64, 'Order ID hash must be 64 characters (SHA-256)');
    }

    public static function fromOrder(Order $order, string $analyticsSalt, bool $isBusinessUser): self
    {
        Assert::notNull($order->products, 'Order must have products loaded (detail mode)');
        Assert::notEmpty($order->products, 'Order must have at least one product');

        $orderIdHashed = OrderAnalyticsHash::fromReference($order->reference, $analyticsSalt)->value;

        return new self(
            insertId: self::generateInsertId($orderIdHashed),
            userId: (string) $order->customer->id,
            timestamp: $order->orderPlacedAt->getTimestamp(),
            orderIdHashed: $orderIdHashed,
            totalIncVat: $order->totalGross,
            subTotalExclShipping: $order->subTotalNet,
            vat: $order->taxValue,
            shippingTotal: $order->shippingTotalNet,
            totalExclVat: $order->totalGross - ($order->taxValue ?? 0.0),
            paymentMethod: PaymentMethodNormaliser::normalise($order->paymentMethod->value),
            isPreOrder: $order->preOrderStatus !== PreOrderStatus::None,
            isBusinessUser: $isBusinessUser,
            shippingCountry: $order->shippingAddress->country,
            billingCountry: $order->billingAddress->country,
            hasUkShipping: \in_array($order->shippingAddress->country, self::UK_COUNTRIES, true),
            itemCount: \count($order->products),
            totalQuantity: self::sumQuantities($order->products),
            cart: self::buildCart($order->products),
        );
    }

    /**
     * @return array{event: string, properties: array<string, mixed>}
     */
    public function toMixpanelFormat(): array
    {
        return [
            'event' => self::EVENT_NAME,
            'properties' => [
                'time' => $this->timestamp,
                '$user_id' => $this->userId,
                '$insert_id' => $this->insertId,
                'order_id_hashed' => $this->orderIdHashed,
                'total_inc_vat' => $this->totalIncVat,
                'sub_total_excl_shipping' => $this->subTotalExclShipping,
                'vat' => $this->vat ?? 0.0,
                'shipping_total' => $this->shippingTotal,
                'total_excl_vat' => $this->totalExclVat,
                'currency' => self::CURRENCY,
                'payment_method' => $this->paymentMethod,
                'source' => self::SOURCE,
                'is_quote' => false,
                'is_pre_order' => $this->isPreOrder,
                'user_is_business_user' => $this->isBusinessUser,
                'order_shipping_country' => $this->shippingCountry,
                'order_billing_country' => $this->billingCountry,
                'has_uk_shipping_address' => $this->hasUkShipping,
                'item_count' => $this->itemCount,
                'total_quantity' => $this->totalQuantity,
                'cart' => $this->cart,
            ],
        ];
    }

    public function getOrderHash(): string
    {
        return $this->orderIdHashed;
    }

    public static function hashOrderId(int $reference, string $analyticsSalt): string
    {
        return \hash('sha256', $reference . $analyticsSalt);
    }

    private static function generateInsertId(string $orderIdHashed): string
    {
        return self::INSERT_ID_PREFIX . '-' . \mb_substr($orderIdHashed, 0, 32);
    }

    /**
     * @param array<int, OrderProduct> $products
     */
    private static function sumQuantities(array $products): int
    {
        return \array_reduce(
            $products,
            static fn(int $carry, OrderProduct $product): int => $carry + $product->quantity,
            0,
        );
    }

    /**
     * @param array<int, OrderProduct> $products
     * @return list<array{sku: string, name: string, price: float, quantity: int, total: float, position: int}>
     */
    private static function buildCart(array $products): array
    {
        $cart = [];
        $position = 1;

        foreach ($products as $product) {
            $cart[] = [
                'sku' => $product->sku,
                'name' => $product->title,
                'price' => $product->price,
                'quantity' => $product->quantity,
                'total' => $product->total,
                'position' => $position,
            ];
            $position++;
        }

        return $cart;
    }
}
