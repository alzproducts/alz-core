<?php

declare(strict_types=1);

namespace App\Application\Mixpanel\UseCases;

use App\Application\Contracts\ErrorReporterInterface;
use App\Application\Contracts\MixpanelClientInterface;
use App\Application\Contracts\Shopwired\CustomerRepositoryInterface;
use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Application\Mixpanel\Results\SyncOrdersToMixpanelResult;
use App\Application\Shopwired\Enums\OrderQueryMode;
use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Catalog\Order\ValueObjects\OrderAnalyticsHashMatcher;
use App\Domain\Catalog\Order\ValueObjects\OrderProduct;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\PayloadSerializationException;
use App\Domain\Exceptions\Api\UnexpectedApiResultException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\ValueObjects\DateRange;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class SyncOrdersToMixpanelUseCase
{
    private const int INGESTION_BUFFER_HOURS = 4;

    private const int EXPORT_LOOKBACK_HOURS = 24;

    private const int EXPORT_CHUNK_DAYS = 7;

    public function __construct(
        private OrderRepositoryInterface $orderRepository,
        private CustomerRepositoryInterface $customerRepository,
        private MixpanelClientInterface $mixpanel,
        private ErrorReporterInterface $errorReporter,
        private string $analyticsSalt,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param DateTimeImmutable $from
     * @param DateTimeImmutable $to
     *
     * @return SyncOrdersToMixpanelResult
     *
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     * @throws UnexpectedApiResultException
     * @throws PayloadSerializationException
     * @throws DatabaseOperationFailedException
     * @throws MissingRequiredDataException
     */
    public function execute(DateTimeImmutable $from, DateTimeImmutable $to): SyncOrdersToMixpanelResult
    {
        $now = new DateTimeImmutable();
        $bufferCutoff = $now->modify('-' . self::INGESTION_BUFFER_HOURS . ' hours');
        $adjustedTo = ($to > $bufferCutoff) ? $bufferCutoff : $to;

        $this->logger->info('Starting Mixpanel order sync', [
            'from' => $from->format('Y-m-d H:i:s'),
            'to' => $to->format('Y-m-d H:i:s'),
            'adjusted_to' => $adjustedTo->format('Y-m-d H:i:s'),
            'buffer_applied' => $to > $bufferCutoff,
        ]);

        $existingHashes = $this->getExistingHashes($from, $to);

        $this->logger->info('Retrieved existing order hashes from Mixpanel', [
            'count' => \count($existingHashes),
        ]);

        $orders = $this->orderRepository->getOrdersInDateRange($from, $adjustedTo, OrderQueryMode::WithoutTestOrdersOrDuplicateReferences);

        if ($orders === []) {
            $this->logger->info('No orders found in date range', [
                'from' => $from->format('Y-m-d H:i:s'),
                'adjusted_to' => $adjustedTo->format('Y-m-d H:i:s'),
            ]);

            return SyncOrdersToMixpanelResult::empty();
        }

        $this->logger->info('Retrieved orders from database', [
            'count' => \count($orders),
        ]);

        $existingHashSet = \array_flip($existingHashes);
        $ordersToSync = $this->filterNewOrders($orders, $existingHashSet);

        $skippedCount = \max(0, \count($orders) - \count($ordersToSync));

        $this->logger->info('Filtered orders for sync', [
            'total' => \count($orders),
            'to_sync' => \count($ordersToSync),
            'skipped' => $skippedCount,
        ]);

        if ($ordersToSync === []) {
            return new SyncOrdersToMixpanelResult(
                ordersInRange: \count($orders),
                skipped: $skippedCount,
                synced: 0,
                checkoutEventsCreated: 0,
                productEventsCreated: 0,
            );
        }

        $validOrders = $this->filterOrdersWithValidSkus($ordersToSync);
        $emptySkuSkipped = \max(0, \count($ordersToSync) - \count($validOrders));
        $skippedCount += $emptySkuSkipped;

        if ($validOrders === []) {
            $this->logger->info('All remaining orders filtered out by empty-SKU gate', [
                'orders_in_range' => \count($orders),
                'skipped' => $skippedCount,
            ]);

            return new SyncOrdersToMixpanelResult(
                ordersInRange: \count($orders),
                skipped: $skippedCount,
                synced: 0,
                checkoutEventsCreated: 0,
                productEventsCreated: 0,
            );
        }

        $customerTradeMap = $this->getCustomerTradeMap($validOrders);

        $this->mixpanel->importOrders($validOrders, $customerTradeMap);

        $productEventsCount = $this->countProductEvents($validOrders);

        $this->logger->info('Mixpanel order sync completed', [
            'orders_synced' => \count($validOrders),
            'checkout_events' => \count($validOrders),
            'product_events' => $productEventsCount,
            'total_events' => \count($validOrders) + $productEventsCount,
        ]);

        return new SyncOrdersToMixpanelResult(
            ordersInRange: \count($orders),
            skipped: $skippedCount,
            synced: \count($validOrders),
            checkoutEventsCreated: \count($validOrders),
            productEventsCreated: $productEventsCount,
        );
    }

    /**
     * @return array<string>
     *
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     * @throws UnexpectedApiResultException
     */
    private function getExistingHashes(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $exportFrom = $from->modify('-' . self::EXPORT_LOOKBACK_HOURS . ' hours');

        $exportRange = new DateRange($exportFrom, $to);
        $chunks = $exportRange->chunk(self::EXPORT_CHUNK_DAYS);

        if (\count($chunks) === 1) {
            return $this->mixpanel->getExistingOrderHashes($chunks[0]->from, $chunks[0]->to);
        }

        $this->logger->info('Chunking Mixpanel export query', [
            'chunks' => \count($chunks),
            'from' => $exportFrom->format('Y-m-d H:i:s'),
            'to' => $to->format('Y-m-d H:i:s'),
        ]);

        $hashSet = [];

        foreach ($chunks as $index => $chunk) {
            $chunkHashes = $this->mixpanel->getExistingOrderHashes($chunk->from, $chunk->to);

            foreach ($chunkHashes as $hash) {
                $hashSet[$hash] = true;
            }

            $this->logger->debug('Export chunk completed', [
                'chunk' => $index + 1,
                'of' => \count($chunks),
                'hashes' => \count($chunkHashes),
                'from' => $chunk->from->format('Y-m-d H:i:s'),
                'to' => $chunk->to->format('Y-m-d H:i:s'),
            ]);
        }

        return \array_keys($hashSet);
    }

    /**
     * @param list<Order> $orders
     * @param array<string, int|string> $existingHashSet
     *
     * @return list<Order>
     */
    private function filterNewOrders(array $orders, array $existingHashSet): array
    {
        $newOrders = [];

        foreach ($orders as $order) {
            $exists = OrderAnalyticsHashMatcher::existsInHashes(
                $existingHashSet,
                $order->reference,
                $order->orderPlacedAt,
                $this->analyticsSalt,
            );

            if (!$exists) {
                $newOrders[] = $order;
            }
        }

        return $newOrders;
    }

    /**
     * @param list<Order> $orders
     *
     * @return list<Order>
     */
    private function filterOrdersWithValidSkus(array $orders): array
    {
        $validOrders = [];

        foreach ($orders as $order) {
            if ($order->products !== null && !self::orderHasEmptySku($order)) {
                $validOrders[] = $order;

                continue;
            }

            $emptySkuProducts = $order->products !== null
                ? \array_values(\array_filter(
                    $order->products,
                    static fn(OrderProduct $p): bool => $p->sku === '',
                ))
                : [];

            $context = [
                'order_id' => $order->id,
                'order_reference' => $order->reference,
                'empty_sku_product_ids' => \array_map(
                    static fn(OrderProduct $p): int => $p->productId,
                    $emptySkuProducts,
                ),
            ];

            $this->logger->warning('Skipping order with empty-SKU products from Mixpanel sync', $context);

            $this->errorReporter->report(
                new MissingRequiredDataException(
                    dataType: 'product SKU',
                    operation: 'Mixpanel order sync',
                    resolution: \sprintf(
                        'Order #%d has %d product(s) with empty SKU — apply overrides via order_product_extra_data',
                        $order->reference,
                        \count($emptySkuProducts),
                    ),
                ),
                $context,
            );
        }

        return $validOrders;
    }

    private static function orderHasEmptySku(Order $order): bool
    {
        if ($order->products === null) {
            return false;
        }

        return \array_any(
            $order->products,
            static fn(OrderProduct $product): bool => $product->sku === '',
        );
    }

    /**
     * @param list<Order> $orders
     *
     * @return array<int, bool>
     *
     * @throws MissingRequiredDataException
     * @throws DatabaseOperationFailedException
     */
    private function getCustomerTradeMap(array $orders): array
    {
        $customerIds = \array_values(\array_unique(
            \array_map(static fn(Order $order): int => $order->customer->id, $orders),
        ));

        $tradeMap = $this->customerRepository->getTradeStatusByIds($customerIds);

        $missingIds = \array_diff($customerIds, \array_keys($tradeMap));

        if ($missingIds !== []) {
            throw new MissingRequiredDataException(
                dataType: 'customer trade status',
                operation: 'Mixpanel order sync',
                resolution: \sprintf(
                    'Customer IDs not found in local database: %s. Run customer sync first.',
                    \implode(', ', $missingIds),
                ),
            );
        }

        return $tradeMap;
    }

    /**
     * @param list<Order> $orders
     *
     * @return int<0, max>
     */
    private function countProductEvents(array $orders): int
    {
        $count = \array_reduce(
            $orders,
            static fn(int $carry, Order $order): int => $carry + ($order->products !== null ? \count($order->products) : 0),
            0,
        );

        return \max(0, $count);
    }
}
