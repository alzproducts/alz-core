<?php

declare(strict_types=1);

namespace App\Infrastructure\Conversion\CallTracking\Repositories;

use App\Application\Contracts\Conversion\CallTracking\CallTrackingActionRepositoryInterface;
use App\Application\Conversion\CallTracking\DTOs\RecoverableCallActionDTO;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\ContactSubmission\Enums\ActionStatus;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\ClaimedActions\Repositories\AbstractClaimedActionRepository;
use App\Infrastructure\Conversion\CallTracking\Models\CallTrackingActionModel;
use DateTimeImmutable;
use Override;

/**
 * @extends AbstractClaimedActionRepository<CallTrackingActionModel, RecoverableCallActionDTO>
 */
final readonly class EloquentCallTrackingActionRepository extends AbstractClaimedActionRepository implements CallTrackingActionRepositoryInterface
{
    #[Override]
    protected function modelClass(): string
    {
        return CallTrackingActionModel::class;
    }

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
                'status' => ActionStatus::Pending,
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
    public function findCallTime(string $actionId): ?DateTimeImmutable
    {
        return $this->gateway->firstWhereAll(CallTrackingActionModel::class, ['id' => $actionId], ['trackedCall'])
            ?->trackedCall
            ?->created_at
            ->toDateTimeImmutable();
    }

    /** @return list<string> */
    #[Override]
    protected function recoverableRelations(): array
    {
        return ['trackedCall'];
    }
}
