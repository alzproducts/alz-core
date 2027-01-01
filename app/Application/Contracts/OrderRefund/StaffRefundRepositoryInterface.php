<?php

declare(strict_types=1);

namespace App\Application\Contracts\OrderRefund;

use App\Application\OrderRefund\DTOs\NewStaffRefundDTO;
use App\Application\OrderRefund\DTOs\StaffRefundDTO;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\OrderRefund\Enums\RefundState;
use App\Domain\OrderRefund\Enums\RefundStep;
use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use DateTimeImmutable;

interface StaffRefundRepositoryInterface
{
    /**
     * @return bool false when the Linnworks refund was started before
     *
     * @throws DatabaseExceptionInterface
     */
    public function start(NewStaffRefundDTO $refund): bool;

    /**
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     */
    public function get(string $id): StaffRefundDTO;

    /**
     * @param list<int> $linnworksRefundIds
     *
     * @return array<int, StaffRefundDTO> by Linnworks refund ID
     *
     * @throws DatabaseExceptionInterface
     */
    public function byLinnworksIds(array $linnworksRefundIds): array;

    /**
     * @return list<StaffRefundDTO>
     *
     * @throws DatabaseExceptionInterface
     */
    public function onOrder(int $orderExternalId): array;

    /**
     * Takes a queued refund for sending.
     *
     * @return bool false when it is not queued, or another refund on the order may still be being made
     *
     * @throws DatabaseExceptionInterface
     */
    public function claim(string $id, DateTimeImmutable $now): bool;

    /**
     * Puts a claimed refund back in the queue. Only for one that was certainly not sent.
     *
     * @throws DatabaseExceptionInterface
     */
    public function release(string $id): void;

    /**
     * @return bool false when the refund is neither refused nor missing
     *
     * @throws DatabaseExceptionInterface
     */
    public function queueAgain(string $id, PenceAmount $amount, DateTimeImmutable $now): bool;

    /**
     * @return bool false when the refund is not being sent
     *
     * @throws DatabaseExceptionInterface
     */
    public function markUnconfirmed(string $id, DateTimeImmutable $now): bool;

    /**
     * @return bool false when the refund has left the state it is moved from
     *
     * @throws DatabaseExceptionInterface
     */
    public function move(string $id, RefundState $from, RefundState $to): bool;

    /**
     * @param PenceAmount $amount what ShopWired refunded
     *
     * @return bool false when the refund was already marked as made
     *
     * @throws DatabaseExceptionInterface
     */
    public function markMade(string $id, ?int $shopwiredRefundId, PenceAmount $amount): bool;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function planLook(string $id, int $looks, DateTimeImmutable $nextLookAt): void;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function markStepDone(string $id, RefundStep $step, DateTimeImmutable $now): void;
}
