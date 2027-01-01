<?php

declare(strict_types=1);

namespace App\Infrastructure\OrderRefund\Repositories;

use App\Application\Contracts\OrderRefund\StaffRefundRepositoryInterface;
use App\Application\OrderRefund\DTOs\NewStaffRefundDTO;
use App\Application\OrderRefund\DTOs\StaffRefundDTO;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\OrderRefund\Enums\RefundState;
use App\Domain\OrderRefund\Enums\RefundStep;
use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use App\Infrastructure\Persistence\EloquentGateway;
use App\Infrastructure\Persistence\Models\OrderRefund\StaffRefundModel;
use DateTimeImmutable;
use LogicException;
use Override;

final readonly class EloquentStaffRefundRepository implements StaffRefundRepositoryInterface
{
    public function __construct(
        private EloquentGateway $eloquentGateway,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function start(NewStaffRefundDTO $refund): bool
    {
        return $this->eloquentGateway->insertOrIgnore(StaffRefundModel::class, [
            'linnworks_refund_id' => $refund->linnworksRefundId,
            'linnworks_order_id' => $refund->linnworksOrderId->value,
            'order_external_id' => $refund->order->externalId,
            'order_reference' => $refund->order->reference,
            'amount_pence' => $refund->amount->pence,
            'state' => RefundState::Queued->value,
            'queued_at' => $refund->queuedAt,
        ]);
    }

    /**
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     */
    #[Override]
    public function get(string $id): StaffRefundDTO
    {
        return $this->eloquentGateway->findOrFail(StaffRefundModel::class, 'id', $id, entityTypeName: 'StaffRefund', mapper: StaffRefundModelMapper::toDto(...));
    }

    /**
     * @param list<int> $linnworksRefundIds
     *
     * @return array<int, StaffRefundDTO>
     *
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function byLinnworksIds(array $linnworksRefundIds): array
    {
        $refunds = [];
        foreach ($this->rows('linnworks_refund_id', $linnworksRefundIds) as $refund) {
            $refunds[$refund->tag->linnworksRefundId] = $refund;
        }

        return $refunds;
    }

    /**
     * @return list<StaffRefundDTO>
     *
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function onOrder(int $orderExternalId): array
    {
        return $this->rows('order_external_id', [$orderExternalId]);
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function claim(string $id, DateTimeImmutable $now): bool
    {
        try {
            return $this->change($id, [RefundState::Queued], ['state' => RefundState::Sending->value, 'sending_at' => $now]);
        } catch (DuplicateRecordException) {
            // intentional: staff_refunds_one_sending_per_order refused it, as another refund on the order is under way. That wait is no failed check, so the hour for those restarts.
            $this->change($id, [RefundState::Queued], ['queued_at' => $now]);

            return false;
        }
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function release(string $id): void
    {
        $this->change($id, [RefundState::Sending], ['state' => RefundState::Queued->value, 'sending_at' => null]);
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function queueAgain(string $id, PenceAmount $amount, DateTimeImmutable $now): bool
    {
        return $this->change($id, [RefundState::Refused, RefundState::Missing], [
            'state' => RefundState::Queued->value,
            'amount_pence' => $amount->pence,
            'queued_at' => $now,
            'sending_at' => null,
            'looks' => 0,
            'next_look_at' => null,
        ]);
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function markUnconfirmed(string $id, DateTimeImmutable $now): bool
    {
        return $this->change($id, [RefundState::Sending], ['state' => RefundState::Unconfirmed->value, 'looks' => 0, 'next_look_at' => $now]);
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function move(string $id, RefundState $from, RefundState $to): bool
    {
        return $this->change($id, [$from], ['state' => $to->value, 'next_look_at' => null]);
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function markMade(string $id, ?int $shopwiredRefundId, PenceAmount $amount): bool
    {
        $notMade = \array_values(\array_filter(RefundState::cases(), static fn(RefundState $state): bool => $state !== RefundState::Made));

        return $this->change($id, $notMade, [
            'state' => RefundState::Made->value,
            'shopwired_refund_id' => $shopwiredRefundId,
            'amount_pence' => $amount->pence,
            'next_look_at' => null,
        ]);
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function planLook(string $id, int $looks, DateTimeImmutable $nextLookAt): void
    {
        $this->change($id, [RefundState::Unconfirmed], ['looks' => $looks, 'next_look_at' => $nextLookAt]);
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function markStepDone(string $id, RefundStep $step, DateTimeImmutable $now): void
    {
        $column = match ($step) {
            RefundStep::Linnworks => 'linnworks_actioned_at',
            RefundStep::Status => 'status_set_at',
            RefundStep::Receipt => 'receipt_created_at',
            RefundStep::ShopWired => throw new LogicException('A made refund is marked through markMade()'),
        };

        $this->change($id, [RefundState::Made], [$column => $now]);
    }

    /**
     * @param list<int> $values
     *
     * @return list<StaffRefundDTO>
     *
     * @throws DatabaseExceptionInterface
     */
    private function rows(string $column, array $values): array
    {
        if ($values === []) {
            return [];
        }

        /** @var list<StaffRefundModel> $rows */
        $rows = \array_values($this->eloquentGateway->findMany(StaffRefundModel::class, $column, $values)->all());

        return \array_map(StaffRefundModelMapper::toDto(...), $rows);
    }

    /**
     * @param non-empty-list<RefundState> $from the states the change is allowed from
     * @param array<string, mixed> $changes
     *
     * @return bool false when the refund was in another state
     *
     * @throws DatabaseExceptionInterface
     */
    private function change(string $id, array $from, array $changes): bool
    {
        $states = \array_map(static fn(RefundState $state): string => $state->value, $from);

        return $this->eloquentGateway->transact(
            static fn(): int => StaffRefundModel::query()->whereKey($id)->whereIn('state', $states)->update($changes),
        ) > 0;
    }
}
