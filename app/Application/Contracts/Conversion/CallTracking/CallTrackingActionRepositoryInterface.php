<?php

declare(strict_types=1);

namespace App\Application\Contracts\Conversion\CallTracking;

use App\Application\Contracts\ClaimedActionRepositoryInterface;
use App\Application\Conversion\CallTracking\DTOs\RecoverableCallActionDTO;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Uuid;
use DateTimeImmutable;

/**
 * @extends ClaimedActionRepositoryInterface<RecoverableCallActionDTO>
 */
interface CallTrackingActionRepositoryInterface extends ClaimedActionRepositoryInterface
{
    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function create(Uuid $visitId, Uuid $callId, AdPlatform $platform): Uuid;

    /**
     * @return DateTimeImmutable|null Null when the action has no linked call
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function findCallTime(string $actionId): ?DateTimeImmutable;
}
