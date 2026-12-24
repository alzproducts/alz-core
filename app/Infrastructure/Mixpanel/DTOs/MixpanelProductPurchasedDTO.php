<?php

declare(strict_types=1);

namespace App\Infrastructure\Mixpanel\DTOs;

use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Catalog\Order\ValueObjects\OrderAnalyticsHash;
use App\Domain\Catalog\Order\ValueObjects\OrderProduct;
use App\Infrastructure\Mixpanel\MixpanelConfig;
use App\Infrastructure\Mixpanel\Normalizers\PaymentMethodNormaliser;
use Webmozart\Assert\Assert;

final readonly class MixpanelProductPurchasedDTO
{
    private const string EVENT_NAME = 'Product Purchased';
    private const string INSERT_ID_PREFIX = 'PP';
    private const string SOURCE = 'backend-sync';
    private const string CURRENCY = 'GBP';

    public function __construct(
        public string $insertId,
        public string $userId,
        public int $timestamp,
        public string $orderIdHashed,
        public string $sku,
        public string $name,
        public float $price,
        public int $quantity,
        public float $total,
        public string $paymentMethod,
        public string $shippingCountry,
        public bool $isBusinessUser,
    ) {
        Assert::notEmpty($insertId, 'Insert ID cannot be empty');
        Assert::lessThanEq(\mb_strlen($insertId), MixpanelConfig::MAX_INSERT_ID_LENGTH, 'Insert ID must be ≤' . MixpanelConfig::MAX_INSERT_ID_LENGTH . ' characters');
        Assert::notEmpty($userId, 'User ID cannot be empty');
        Assert::greaterThan($timestamp, 0, 'Timestamp must be positive Unix time');
        Assert::notEmpty($orderIdHashed, 'Order ID hash cannot be empty');
        Assert::length($orderIdHashed, 64, 'Order ID hash must be 64 characters (SHA-256)');
        Assert::notEmpty($sku, 'Product SKU cannot be empty');
    }

    public static function fromOrderProduct(
        Order $order,
        OrderProduct $product,
        string $frontendOrderHashSalt,
        bool $isBusinessUser,
    ): self {
        Assert::notEmpty($frontendOrderHashSalt, 'Analytics salt cannot be empty');

        $orderIdHashed = OrderAnalyticsHash::fromReference($order->reference, $frontendOrderHashSalt)->value;

        return new self(
            insertId: self::generateInsertId($orderIdHashed, $product->productId),
            userId: (string) $order->customer->id,
            timestamp: $order->orderPlacedAt->getTimestamp(),
            orderIdHashed: $orderIdHashed,
            sku: $product->sku,
            name: $product->title,
            price: $product->price,
            quantity: $product->quantity,
            total: $product->total,
            paymentMethod: PaymentMethodNormaliser::normalise($order->paymentMethod->value),
            shippingCountry: $order->shippingAddress->country,
            isBusinessUser: $isBusinessUser,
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
                'sku' => $this->sku,
                'name' => $this->name,
                'price' => $this->price,
                'quantity' => $this->quantity,
                'total' => $this->total,
                'currency' => self::CURRENCY,
                'payment_method' => $this->paymentMethod,
                'source' => self::SOURCE,
                'is_quote' => false,
                'user_is_business_user' => $this->isBusinessUser,
                'order_shipping_country' => $this->shippingCountry,
            ],
        ];
    }

    public function getOrderHash(): string
    {
        return $this->orderIdHashed;
    }

    private static function generateInsertId(string $orderIdHashed, ?int $productId): string
    {
        Assert::notNull($productId, 'Product ID is required: lines without one would share an insert ID');

        $orderPart = \mb_substr($orderIdHashed, 0, 16);
        $productIdHash = \hash('sha256', (string) $productId);
        $productPart = \mb_substr($productIdHash, 0, 8);

        return self::INSERT_ID_PREFIX . '-' . $orderPart . '-' . $productPart;
    }
}
