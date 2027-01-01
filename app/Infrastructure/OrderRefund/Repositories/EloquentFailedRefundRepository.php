<?php

declare(strict_types=1);

namespace App\Infrastructure\OrderRefund\Repositories;

use App\Application\Contracts\OrderRefund\FailedRefundRepositoryInterface;
use App\Application\OrderRefund\DTOs\FailedRefundDTO;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\OrderRefund\Enums\RefundStep;
use App\Infrastructure\Persistence\EloquentGateway;
use App\Infrastructure\Persistence\Models\OrderRefund\FailedRefundModel;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Collection;
use Override;

final readonly class EloquentFailedRefundRepository implements FailedRefundRepositoryInterface
{
    public function __construct(
        private EloquentGateway $eloquentGateway,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function record(string $staffRefundId, RefundStep $step, string $reason, DateTimeImmutable $now): bool
    {
        return $this->eloquentGateway->insertOrIgnore(FailedRefundModel::class, [
            'staff_refund_id' => $staffRefundId,
            'step' => $step->value,
            'reason' => $reason,
            'created_at' => $now,
        ]);
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function clear(string $staffRefundId, RefundStep $step): void
    {
        $this->eloquentGateway->deleteWhereAll(FailedRefundModel::class, ['staff_refund_id' => $staffRefundId, 'step' => $step->value]);
    }

    /**
     * @throws DatabaseExceptionInterface
     * @throws RecordNotFoundException
     */
    #[Override]
    public function get(string $id): FailedRefundDTO
    {
        return $this->eloquentGateway->findOrFail(FailedRefundModel::class, 'id', $id, ['refund'], 'FailedRefund', self::toDto(...));
    }

    /**
     * @return list<FailedRefundDTO>
     *
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function all(): array
    {
        $rows = $this->eloquentGateway->query(
            static fn(): Collection => FailedRefundModel::query()->with('refund')->orderByDesc('created_at')->get(),
        );

        return \array_values($rows->map(self::toDto(...))->all());
    }

    /**
     * @return list<RefundStep>
     *
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function stepsOf(string $staffRefundId): array
    {
        $rows = $this->eloquentGateway->query(
            static fn(): Collection => FailedRefundModel::query()->where('staff_refund_id', $staffRefundId)->get(),
        );

        return \array_values($rows->map(static fn(FailedRefundModel $row): RefundStep => RefundStep::from($row->step))->all());
    }

    private static function toDto(FailedRefundModel $row): FailedRefundDTO
    {
        return new FailedRefundDTO(
            id: $row->id,
            refund: StaffRefundModelMapper::toDto($row->refund),
            step: RefundStep::from($row->step),
            reason: $row->reason,
            failedAt: $row->created_at,
        );
    }
}
