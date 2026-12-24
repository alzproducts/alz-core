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
        return \array_values(\array_filter($orders, $this->passes(...)));
    }

    private function passes(Order $order): bool
    {
        if ($order->products === null || self::emptySkuProducts($order) !== []) {
            $this->reportSkipped($order);

            return false;
        }

        if (\array_any($order->products, static fn(OrderProduct $p): bool => $p->productId === null)) {
            $this->logger->info('Skipping order with a line that has no product ID from Mixpanel sync', ['order_id' => $order->id]);

            return false;
        }

        return true;
    }

    private function reportSkipped(Order $order): void
    {
        $emptySkuProducts = self::emptySkuProducts($order);

        $context = [
            'order_id' => $order->id,
            'order_reference' => $order->reference,
            'empty_sku_product_ids' => \array_map(
                static fn(OrderProduct $p): ?int => $p->productId,
                $emptySkuProducts,
            ),
        ];

        $this->logger->warning('Skipping order with empty-SKU products from Mixpanel sync', $context);

        $this->errorReporter->report(self::missingSkuException($order, \count($emptySkuProducts)), $context);
    }

    /**
     * @return list<OrderProduct> those an SKU override can fix, which needs a product ID
     */
    private static function emptySkuProducts(Order $order): array
    {
        return \array_values(\array_filter(
            $order->products ?? [],
            static fn(OrderProduct $p): bool => $p->sku === '' && $p->productId !== null,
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
