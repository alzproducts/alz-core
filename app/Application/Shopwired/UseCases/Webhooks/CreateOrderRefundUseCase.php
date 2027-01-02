<?php

declare(strict_types=1);

namespace App\Application\Shopwired\UseCases\Webhooks;

use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Application\OrderRefund\UseCases\ConfirmRefundFromShopwiredUseCase;
use App\Domain\Catalog\Order\ValueObjects\OrderRefund;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class CreateOrderRefundUseCase
{
    public function __construct(
        private OrderRepositoryInterface $orderRepository,
        private ShopwiredSyncDispatcherInterface $dispatcher,
        private ConfirmRefundFromShopwiredUseCase $confirmRefund,
        private LoggerInterface $logger,
        private int $webhookStalenessHours,
    ) {}

    /**
     * @throws ResourceNotFoundException
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     */
    public function execute(DateTimeImmutable $eventTime, int $webhookId, IntId $orderId, OrderRefund $refund): void
    {
        $this->logger->info('Processing order refund webhook', ['webhook_id' => $webhookId, 'order_id' => $orderId->value, 'refund_id' => $refund->externalId]);
        $context = ['webhook_id' => $webhookId, 'order_id' => $orderId->value, 'refund_id' => $refund->externalId];

        if ($this->isStale($eventTime)) {
            $this->logger->info('Discarding stale order refund webhook', $context);

            return;
        }

        $this->confirmRefund->execute($orderId, $refund);
        if (! $this->store($orderId, $refund)) {
            $this->logger->info('Discarding duplicate order refund webhook', $context);

            return;
        }

        $this->dispatcher->dispatchOrderSync($orderId);
        $this->logger->info('Order refund webhook processed — sync queued', $context);
    }

    private function isStale(DateTimeImmutable $eventTime): bool
    {
        return $eventTime < (new DateTimeImmutable())->setTimestamp(\time() - ($this->webhookStalenessHours * 3600));
    }

    /**
     * @return bool false when the refund was stored before
     *
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     */
    private function store(IntId $orderId, OrderRefund $refund): bool
    {
        try {
            $this->orderRepository->addRefund($orderId, $refund);

            return true;
        } catch (DuplicateRecordException) {
            return false;
        }
    }
}
