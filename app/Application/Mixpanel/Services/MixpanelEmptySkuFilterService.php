<?php

declare(strict_types=1);

namespace App\Application\Mixpanel\Services;

use App\Application\Contracts\ErrorReporterInterface;
use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Catalog\Order\ValueObjects\OrderProduct;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use Psr\Log\LoggerInterface;

final readonly class MixpanelEmptySkuFilterService
{
    public function __construct(
        private LoggerInterface $logger,
        private ErrorReporterInterface $errorReporter,
    ) {}

    /**
     * @param list<Order> $orders
     *
     * @return list<Order>
     */
    public function passing(array $orders): array
    {
        $validOrders = [];

        foreach ($orders as $order) {
            if ($order->products !== null && self::emptySkuProducts($order) === []) {
                $validOrders[] = $order;

                continue;
            }

            $this->reportSkipped($order);
        }

        return $validOrders;
    }

    private function reportSkipped(Order $order): void
    {
        $emptySkuProducts = self::emptySkuProducts($order);

        $context = [
            'order_id' => $order->id,
            'order_reference' => $order->reference,
            'empty_sku_product_ids' => \array_map(
                static fn(OrderProduct $p): int => $p->productId,
                $emptySkuProducts,
            ),
        ];

        $this->logger->warning('Skipping order with empty-SKU products from Mixpanel sync', $context);

        $this->errorReporter->report(self::missingSkuException($order, \count($emptySkuProducts)), $context);
    }

    /**
     * @return list<OrderProduct>
     */
    private static function emptySkuProducts(Order $order): array
    {
        return \array_values(\array_filter(
            $order->products ?? [],
            static fn(OrderProduct $p): bool => $p->sku === '',
        ));
    }

    private static function missingSkuException(Order $order, int $emptySkuCount): MissingRequiredDataException
    {
        return new MissingRequiredDataException(
            dataType: 'product SKU',
            operation: 'Mixpanel order sync',
            resolution: \sprintf(
                'Order #%d has %d product(s) with empty SKU — apply overrides via order_product_extra_data',
                $order->reference,
                $emptySkuCount,
            ),
        );
    }
}
