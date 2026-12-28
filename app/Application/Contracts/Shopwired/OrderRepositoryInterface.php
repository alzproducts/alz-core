<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Shopwired\Enums\OrderQueryMode;
use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Catalog\Order\ValueObjects\OrderRefund;
use App\Domain\Catalog\Order\ValueObjects\OrderStatus;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\IntId;
use DateTimeImmutable;

/**
 * @extends RepositoryWriteInterface<Order>
 */
interface OrderRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * @throws RecordNotFoundException
     * @throws DatabaseExceptionInterface
     */
    public function getByReference(int $reference): Order;

    /**
     * @return list<Order>
     *
     * @throws DatabaseExceptionInterface
     */
    public function getOrdersInDateRange(DateTimeImmutable $from, DateTimeImmutable $to, OrderQueryMode $mode): array;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function saveFromWebhook(Order $order): void;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseExceptionInterface
     */
    public function updateStatus(IntId $externalId, OrderStatus $status): void;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseExceptionInterface
     */
    public function addRefund(IntId $orderExternalId, OrderRefund $refund): void;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseExceptionInterface
     */
    public function deleteRefund(IntId $orderExternalId, IntId $refundExternalId): void;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseExceptionInterface
     */
    public function deleteByExternalId(IntId $externalId): void;
}
