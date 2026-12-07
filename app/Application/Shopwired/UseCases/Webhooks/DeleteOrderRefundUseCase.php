<?php

declare(strict_types=1);

namespace App\Application\Shopwired\UseCases\Webhooks;

use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Application\Contracts\Shopwired\ShopwiredSyncDispatcherInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Notifications\Events\ManagerAlertEvent;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;

final readonly class DeleteOrderRefundUseCase
{
    public function __construct(
        private OrderRepositoryInterface $orderRepository,
        private ShopwiredSyncDispatcherInterface $dispatcher,
        private LoggerInterface $logger,
        private Dispatcher $eventDispatcher,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(int $webhookId, IntId $orderId, IntId $refundExternalId): void
    {
        $this->logger->info('Processing order refund delete webhook', ['webhook_id' => $webhookId, 'order_id' => $orderId->value, 'refund_id' => $refundExternalId->value]);
        $context = ['webhook_id' => $webhookId, 'order_id' => $orderId->value, 'refund_id' => $refundExternalId->value];

        try {
            $this->orderRepository->deleteRefund($orderId, $refundExternalId);
        } catch (RecordNotFoundException) {
            $this->logger->info('Order refund already deleted — skipping', $context);

            return;
        }

        $this->dispatcher->dispatchOrderSync($orderId);

        $this->logger->info('Order refund deleted — sync queued', $context);

        $this->alertManager($orderId, $refundExternalId, $context);
    }

    /**
     * @param array<string, int> $context
     */
    private function alertManager(IntId $orderId, IntId $refundExternalId, array $context): void
    {
        $this->eventDispatcher->dispatch(new ManagerAlertEvent(
            title: 'ShopWired Order Refund Deleted',
            message: "Refund #{$refundExternalId->value} on order #{$orderId->value} was deleted in ShopWired. Please investigate if this was unexpected.",
            firedAt: new DateTimeImmutable(),
            context: $context,
        ));
    }
}
