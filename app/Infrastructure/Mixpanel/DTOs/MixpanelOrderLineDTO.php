<?php

declare(strict_types=1);

namespace App\Infrastructure\Mixpanel\DTOs;

use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Catalog\Order\ValueObjects\OrderProduct;

final readonly class MixpanelOrderLineDTO
{
    private const string INSERT_ID_PREFIX = 'PP';

    private function __construct(
        public OrderProduct $product,
        public string $insertId,
    ) {}

    /**
     * @return list<self>
     */
    public static function listFromOrder(Order $order, string $orderIdHashed): array
    {
        $lines = [];
        $seenProductIds = [];

        foreach (self::inStableOrder($order->products ?? []) as $index => $product) {
            $insertId = self::productInsertId($orderIdHashed, $product->productId);

            // intentional: Mixpanel drops events that share an insert ID; a product's first line keeps the ID already sent.
            $isFirstOfProduct = $product->productId !== null && ! isset($seenProductIds[$product->productId]);
            $lines[] = new self($product, $isFirstOfProduct ? $insertId : $insertId . '-' . ($index + 1));

            if ($product->productId !== null) {
                $seenProductIds[$product->productId] = true;
            }
        }

        return $lines;
    }

    /**
     * intentional: the database returns an order's lines in no fixed order, and a resent line must keep its insert ID.
     *
     * @param array<int, OrderProduct> $products
     *
     * @return list<OrderProduct>
     */
    private static function inStableOrder(array $products): array
    {
        \usort($products, static fn(OrderProduct $a, OrderProduct $b): int => self::sortKey($a) <=> self::sortKey($b));

        return $products;
    }

    /**
     * @return array{int, string, string, float, int, float}
     */
    private static function sortKey(OrderProduct $product): array
    {
        return [$product->productId ?? 0, $product->sku, $product->title, $product->price, $product->quantity, $product->total];
    }

    private static function productInsertId(string $orderIdHashed, ?int $productId): string
    {
        $orderPart = \mb_substr($orderIdHashed, 0, 16);
        $productPart = \mb_substr(\hash('sha256', (string) $productId), 0, 8);

        return self::INSERT_ID_PREFIX . '-' . $orderPart . '-' . $productPart;
    }
}
