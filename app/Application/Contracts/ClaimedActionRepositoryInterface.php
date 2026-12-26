<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\ContactSubmission\DTOs\ActionClaimDTO;
use App\Application\Enums\ClaimedWrite;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use DateTimeImmutable;

/**
 * A table of actions that one worker at a time claims, works on and settles.
 *
 * @template-covariant T of RecoverableActionInterface
 */
interface ClaimedActionRepositoryInterface
{
    /**
     * @return ActionClaimDTO|null Null when the action is missing, not pending or not yet due
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function claim(string $actionId): ?ActionClaimDTO;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function completeClaim(string $actionId, string $claimToken, ?string $externalId): ClaimedWrite;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function failClaim(string $actionId, string $claimToken, string $errorMessage): ClaimedWrite;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function returnToPending(string $actionId, string $claimToken, int $delaySeconds): ClaimedWrite;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function failUnclaimed(string $actionId, string $errorMessage): bool;

    /**
     * @return list<T>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function findExpiredLeases(DateTimeImmutable $claimedBefore): array;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function releaseExpiredLease(string $actionId, DateTimeImmutable $claimedBefore): bool;

    /**
     * @return list<T>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function findOverduePending(DateTimeImmutable $dueBefore): array;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deferOverduePending(string $actionId, DateTimeImmutable $dueBefore): bool;
}
