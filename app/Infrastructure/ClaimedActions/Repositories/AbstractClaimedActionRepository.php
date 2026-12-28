<?php

declare(strict_types=1);

namespace App\Infrastructure\ClaimedActions\Repositories;

use App\Application\ContactSubmission\DTOs\ActionClaimDTO;
use App\Application\Contracts\ClaimedActionRepositoryInterface;
use App\Application\Contracts\RecoverableActionInterface;
use App\Application\Enums\ClaimedWrite;
use App\Domain\ContactSubmission\Enums\ActionStatus;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\ClaimedActions\Models\AbstractClaimedActionModel;
use App\Infrastructure\Persistence\EloquentGateway;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Str;
use Override;

/**
 * The one place that moves an action row between pending, processing, completed and failed.
 *
 * @template TModel of AbstractClaimedActionModel<T>
 * @template T of RecoverableActionInterface
 *
 * @implements ClaimedActionRepositoryInterface<T>
 */
abstract readonly class AbstractClaimedActionRepository implements ClaimedActionRepositoryInterface
{
    public function __construct(
        protected EloquentGateway $gateway,
    ) {}

    /** @return class-string<TModel> */
    abstract protected function modelClass(): string;

    /**
     * @return list<string> Relations `toRecoverableAction()` reads
     */
    protected function recoverableRelations(): array
    {
        return [];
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
            fn(): ?ActionClaimDTO => $this->newQuery()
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
    public function completeClaim(string $actionId, string $claimToken, ?string $externalId): ClaimedWrite
    {
        return $this->updateClaimed($actionId, $claimToken, [
            'status' => ActionStatus::Completed,
            'external_id' => $externalId,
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
            'status' => ActionStatus::Failed,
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
            'status' => ActionStatus::Pending,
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
            $this->modelClass(),
            ['id' => $actionId, 'status' => ActionStatus::Pending->value],
            ['status' => ActionStatus::Failed, 'error_message' => $errorMessage],
        ) > 0;
    }

    /**
     * @return list<T>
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
            fn(): int => self::whereExpiredLease($this->newQuery(), $claimedBefore)
                ->where('id', $actionId)
                ->update([
                    'status' => ActionStatus::Pending,
                    'claim_token' => null,
                    'next_attempt_at' => new Expression('now()'),
                ]),
        ) > 0;
    }

    /**
     * @return list<T>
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
            fn(): int => self::whereOverduePending($this->newQuery(), $dueBefore)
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
            fn(): int => $this->newQuery()
                ->where('id', $actionId)
                ->where('status', ActionStatus::Pending)
                ->where(static fn(Builder $query): Builder => $query
                    ->whereNull('next_attempt_at')
                    // intentional: queue release times are floored to whole seconds (InteractsWithTime::availableAt)
                    ->orWhereRaw("next_attempt_at <= now() + interval '5 seconds'"))
                ->update([
                    'status' => ActionStatus::Processing,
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
            $this->modelClass(),
            ['id' => $actionId, 'status' => ActionStatus::Processing->value, 'claim_token' => $claimToken],
            [...$data, 'claim_token' => null],
        ) > 0);
    }

    /**
     * @param Closure(Builder<TModel>): Builder<TModel> $predicate
     *
     * @return list<T>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function findRecoverable(Closure $predicate): array
    {
        return $this->gateway->query(
            /** @return list<T> */
            fn(): array => \array_values($predicate($this->newQuery())
                ->with($this->recoverableRelations())
                ->orderBy('created_at')
                ->get()
                ->map(static fn(AbstractClaimedActionModel $model): RecoverableActionInterface => $model->toRecoverableAction())
                ->all()),
        );
    }

    /**
     * @param Builder<TModel> $query
     *
     * @return Builder<TModel>
     */
    private static function whereExpiredLease(Builder $query, DateTimeImmutable $claimedBefore): Builder
    {
        return $query
            ->where('status', ActionStatus::Processing)
            ->where('processing_started_at', '<', self::timestampTz($claimedBefore));
    }

    /**
     * @param Builder<TModel> $query
     *
     * @return Builder<TModel>
     */
    private static function whereOverduePending(Builder $query, DateTimeImmutable $dueBefore): Builder
    {
        return $query
            ->where('status', ActionStatus::Pending)
            ->whereRaw('COALESCE(next_attempt_at, created_at) < ?', [self::timestampTz($dueBefore)]);
    }

    /**
     * Keeps the offset: Laravel formats a DateTimeInterface binding without one.
     */
    private static function timestampTz(DateTimeImmutable $at): string
    {
        return $at->format('Y-m-d H:i:s.uP');
    }

    /** @return Builder<TModel> */
    private function newQuery(): Builder
    {
        return $this->modelClass()::query();
    }
}
