<?php

declare(strict_types=1);

namespace App\Infrastructure\OrderRefund\Repositories;

use App\Application\Contracts\OrderRefund\UnfinishedRefundQueryRepositoryInterface;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\OrderRefund\Enums\RefundState;
use App\Infrastructure\Persistence\EloquentGateway;
use App\Infrastructure\Persistence\Models\OrderRefund\StaffRefundModel;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Override;

final readonly class UnfinishedRefundQueryRepository implements UnfinishedRefundQueryRepositoryInterface
{
    private const string OPEN_STEP_SQL = <<<'SQL'
        EXISTS (
            SELECT 1
            FROM (VALUES ('linnworks', linnworks_actioned_at), ('status', status_set_at), ('receipt', receipt_created_at)) AS s (step, done_at)
            WHERE s.done_at IS NULL
                AND NOT EXISTS (
                    SELECT 1 FROM shopwired.failed_refunds AS f
                    WHERE f.staff_refund_id = staff_refunds.id AND f.step = s.step
                )
        )
        SQL;

    public function __construct(
        private EloquentGateway $eloquentGateway,
    ) {}

    /**
     * @return list<string>
     *
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function queuedUntouchedSince(DateTimeImmutable $time): array
    {
        return $this->ids(self::in(RefundState::Queued)->where('updated_at', '<=', $time));
    }

    /**
     * @return list<string>
     *
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function sendingSince(DateTimeImmutable $time): array
    {
        return $this->ids(self::in(RefundState::Sending)->where('sending_at', '<=', $time));
    }

    /**
     * @return list<string>
     *
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function dueForLook(DateTimeImmutable $now): array
    {
        return $this->ids(self::in(RefundState::Unconfirmed)->where('next_look_at', '<=', $now));
    }

    /**
     * @return list<string>
     *
     * @throws DatabaseExceptionInterface
     */
    #[Override]
    public function stepsUntouchedSince(DateTimeImmutable $time): array
    {
        return $this->ids(self::in(RefundState::Made)->where('updated_at', '<=', $time)->whereRaw(self::OPEN_STEP_SQL));
    }

    /**
     * @return Builder<StaffRefundModel>
     */
    private static function in(RefundState $state): Builder
    {
        return StaffRefundModel::query()->where('state', $state->value);
    }

    /**
     * @param Builder<StaffRefundModel> $query
     *
     * @return list<string>
     *
     * @throws DatabaseExceptionInterface
     */
    private function ids(Builder $query): array
    {
        $rows = $this->eloquentGateway->query(static fn(): array => $query->orderBy('queued_at')->get()->all());

        return \array_values(\array_map(static fn(StaffRefundModel $row): string => $row->id, $rows));
    }
}
