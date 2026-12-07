<?php

declare(strict_types=1);

namespace App\Application\Shopwired\UseCases\Webhooks;

use App\Application\Contracts\Shopwired\OrderRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Notifications\Events\ManagerAlertEvent;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;

final readonly class DeleteOrderUseCase
{
    public function __construct(
        private OrderRepositoryInterface $orderRepository,
        private LoggerInterface $logger,
        private Dispatcher $eventDispatcher,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(int $webhookId, IntId $orderId): void
    {
        $this->logger->info('Processing order delete webhook', ['webhook_id' => $webhookId, 'subject_id' => $orderId->value]);
        $context = ['webhook_id' => $webhookId, 'subject_id' => $orderId->value];

        try {
            $this->orderRepository->deleteByExternalId($orderId);
        } catch (RecordNotFoundException) {
            $this->logger->info('Order already deleted — skipping', $context);

            return;
        }

        $this->logger->info('Order deleted', $context);

        $this->alertManager($orderId, $context);
    }

    /**
     * @param array<string, int> $context
     */
    private function alertManager(IntId $orderId, array $context): void
    {
        $this->eventDispatcher->dispatch(new ManagerAlertEvent(
            title: 'ShopWired Order Deleted',
            message: "Order #{$orderId->value} was deleted in ShopWired. Please investigate if this was unexpected.",
            firedAt: new DateTimeImmutable(),
            context: $context,
        ));
    }
}
