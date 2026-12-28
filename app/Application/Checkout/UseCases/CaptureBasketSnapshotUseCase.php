<?php

declare(strict_types=1);

namespace App\Application\Checkout\UseCases;

use App\Application\Checkout\Commands\BasketSnapshotCommand;
use App\Application\Contracts\Checkout\BasketSnapshotRepositoryInterface;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use Psr\Log\LoggerInterface;

final readonly class CaptureBasketSnapshotUseCase
{
    public function __construct(
        private BasketSnapshotRepositoryInterface $repository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     */
    public function execute(BasketSnapshotCommand $snapshot): void
    {
        $this->logger->info('Basket snapshot received', [
            'ip_hash' => \hash('sha256', $snapshot->ipAddress),
            'basket_total' => $snapshot->basketTotal->formatGross(),
            'has_shipping_method' => $snapshot->shippingMethodId !== null,
            'has_delivery_date' => $snapshot->deliveryDate !== null,
            'has_gift_note' => $snapshot->giftNote !== null,
            'has_vat_relief' => $snapshot->vatRelief !== null,
        ]);

        $id = $this->repository->save($snapshot);

        $this->logSnapshotPersisted($id);
    }

    private function logSnapshotPersisted(string $id): void
    {
        $this->logger->info('Basket snapshot persisted', [
            'snapshot_id' => $id,
        ]);
    }
}
