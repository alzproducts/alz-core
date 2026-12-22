<?php

declare(strict_types=1);

namespace App\Infrastructure\Conversion\CallTracking\Repositories;

use App\Application\ContactSubmission\DTOs\ActionClaimDTO;
use App\Application\Contracts\Conversion\CallTracking\CallTrackingActionRepositoryInterface;
use App\Application\Conversion\CallTracking\DTOs\RecoverableCallActionDTO;
use App\Application\Conversion\Enums\AdPlatform;
use App\Application\Enums\ClaimedWrite;
use App\Domain\Conversion\CallTracking\Enums\CallTrackingActionStatus;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Conversion\CallTracking\Models\CallTrackingActionModel;
use App\Infrastructure\Persistence\EloquentGateway;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Str;
use Override;

final readonly class EloquentCallTrackingActionRepository implements CallTrackingActionRepositoryInterface
{
    public function __construct(
        private EloquentGateway $gateway,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function create(Uuid $visitId, Uuid $callId, AdPlatform $platform): Uuid
    {
        $id = $this->gateway->insertOne(
            CallTrackingActionModel::class,
            [
                'call_tracking_visit_id' => $visitId->value,
                'call_tracking_call_id' => $callId->value,
                'ad_platform' => $platform,
                'status' => CallTrackingActionStatus::Pending,
                'attempts' => 0,
            ],
        );

        return new Uuid($id);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function claim(string $actionId): ?ActionClaimDTO
    {
        $token = Str::uuid()->toString();

        if (! $this->claimDuePending($actionId, $token)) {
            return null;
        }

        return $this->gateway->query(
            static fn(): ?ActionClaimDTO => CallTrackingActionModel::query()
                ->where('id', $actionId)
                ->where('claim_token', $token)
                ->first(['attempts', 'external_id', 'created_at'])
                ?->toActionClaim($token),
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function findCallTime(string $actionId): ?DateTimeImmutable
    {
        return $this->gateway->query(
            static fn(): ?DateTimeImmutable => CallTrackingActionModel::query()
                ->with('trackedCall')
                ->where('id', $actionId)
                ->first()
                ?->trackedCall
                ?->created_at
                ->toDateTimeImmutable(),
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function completeClaim(string $actionId, string $claimToken): ClaimedWrite
    {
        return $this->updateClaimed($actionId, $claimToken, [
            'status' => CallTrackingActionStatus::Completed,
            'completed_at' => new Expression('now()'),
        ]);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function failClaim(string $actionId, string $claimToken, string $errorMessage): ClaimedWrite
    {
        return $this->updateClaimed($actionId, $claimToken, [
            'status' => CallTrackingActionStatus::Failed,
            'error_message' => $errorMessage,
        ]);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function returnToPending(string $actionId, string $claimToken, int $delaySeconds): ClaimedWrite
    {
        return $this->updateClaimed($actionId, $claimToken, [
            'status' => CallTrackingActionStatus::Pending,
            'next_attempt_at' => CarbonImmutable::now()->addSeconds($delaySeconds),
        ]);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function failUnclaimed(string $actionId, string $errorMessage): bool
    {
        return $this->gateway->updateWhereAll(
            CallTrackingActionModel::class,
            ['id' => $actionId, 'status' => CallTrackingActionStatus::Pending->value],
            ['status' => CallTrackingActionStatus::Failed, 'error_message' => $errorMessage],
        ) > 0;
    }

    /**
     * @return list<RecoverableCallActionDTO>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function findExpiredLeases(DateTimeImmutable $claimedBefore): array
    {
        return $this->findRecoverable(
            static fn(Builder $query): Builder => self::whereExpiredLease($query, $claimedBefore),
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function releaseExpiredLease(string $actionId, DateTimeImmutable $claimedBefore): bool
    {
        return $this->gateway->transact(
            static fn(): int => self::whereExpiredLease(CallTrackingActionModel::query(), $claimedBefore)
                ->where('id', $actionId)
                ->update([
                    'status' => CallTrackingActionStatus::Pending,
                    'claim_token' => null,
                    'next_attempt_at' => new Expression('now()'),
                ]),
        ) > 0;
    }

    /**
     * @return list<RecoverableCallActionDTO>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function findOverduePending(DateTimeImmutable $dueBefore): array
    {
        return $this->findRecoverable(
            static fn(Builder $query): Builder => self::whereOverduePending($query, $dueBefore),
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function deferOverduePending(string $actionId, DateTimeImmutable $dueBefore): bool
    {
        return $this->gateway->transact(
            static fn(): int => self::whereOverduePending(CallTrackingActionModel::query(), $dueBefore)
                ->where('id', $actionId)
                ->update(['next_attempt_at' => new Expression('now()')]),
        ) > 0;
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function claimDuePending(string $actionId, string $token): bool
    {
        return $this->gateway->transact(
            static fn(): int => CallTrackingActionModel::query()
                ->where('id', $actionId)
                ->where('status', CallTrackingActionStatus::Pending)
                ->where(static fn(Builder $query): Builder => $query
                    ->whereNull('next_attempt_at')
                    // intentional: queue release times are floored to whole seconds (InteractsWithTime::availableAt)
                    ->orWhereRaw("next_attempt_at <= now() + interval '5 seconds'"))
                ->update([
                    'status' => CallTrackingActionStatus::Processing,
                    'attempts' => new Expression('attempts + 1'),
                    'claim_token' => $token,
                    'processing_started_at' => new Expression('now()'),
                ]),
        ) > 0;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function updateClaimed(string $actionId, string $claimToken, array $data): ClaimedWrite
    {
        return ClaimedWrite::fromRowWritten($this->gateway->updateWhereAll(
            CallTrackingActionModel::class,
            ['id' => $actionId, 'status' => CallTrackingActionStatus::Processing->value, 'claim_token' => $claimToken],
            [...$data, 'claim_token' => null],
        ) > 0);
    }

    /**
     * @param Closure(Builder<CallTrackingActionModel>): Builder<CallTrackingActionModel> $predicate
     *
     * @return list<RecoverableCallActionDTO>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function findRecoverable(Closure $predicate): array
    {
        return $this->gateway->query(
            /** @return list<RecoverableCallActionDTO> */
            static fn(): array => \array_values($predicate(CallTrackingActionModel::query())
                ->with('trackedCall')
                ->orderBy('created_at')
                ->get()
                ->map(static fn(CallTrackingActionModel $model): RecoverableCallActionDTO => $model->toRecoverableAction())
                ->all()),
        );
    }

    /**
     * @param Builder<CallTrackingActionModel> $query
     *
     * @return Builder<CallTrackingActionModel>
     */
    private static function whereExpiredLease(Builder $query, DateTimeImmutable $claimedBefore): Builder
    {
        return $query
            ->where('status', CallTrackingActionStatus::Processing)
            ->where('processing_started_at', '<', self::timestampTz($claimedBefore));
    }

    /**
     * @param Builder<CallTrackingActionModel> $query
     *
     * @return Builder<CallTrackingActionModel>
     */
    private static function whereOverduePending(Builder $query, DateTimeImmutable $dueBefore): Builder
    {
        return $query
            ->where('status', CallTrackingActionStatus::Pending)
            ->whereRaw('COALESCE(next_attempt_at, created_at) < ?', [self::timestampTz($dueBefore)]);
    }

    /**
     * Keeps the offset: Laravel formats a DateTimeInterface binding without one.
     */
    private static function timestampTz(DateTimeImmutable $at): string
    {
        return $at->format('Y-m-d H:i:s.uP');
    }
}
