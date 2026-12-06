<?php

declare(strict_types=1);

namespace App\Application\Contracts\ContactSubmission;

use App\Application\ContactSubmission\DTOs\ActionClaimDTO;
use App\Application\ContactSubmission\DTOs\RecoverableActionDTO;
use App\Application\Conversion\Enums\AdPlatform;
use App\Application\Enums\ClaimedWrite;
use App\Domain\ContactSubmission\Enums\ActionStatus;
use App\Domain\ContactSubmission\Enums\ActionType;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Shared\Money\ValueObjects\Money;
use DateTimeImmutable;

interface ContactSubmissionActionRepositoryInterface
{
    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function create(string $submissionId, ActionType $actionType, ?AdPlatform $adPlatform = null): string;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function createQuoteAction(string $submissionId, AdPlatform $platform, Money $value, DateTimeImmutable $convertedAt): string;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function findActionType(string $actionId): ?ActionType;

    /**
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
     * @param list<string> $conversationIds
     *
     * @return list<string>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function linkedConversationIds(array $conversationIds, string $excludeActionId): array;

    /**
     * @return list<RecoverableActionDTO>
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
     * @return list<RecoverableActionDTO>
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

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function getStatus(string $actionId): ?ActionStatus;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function hasCompletedAction(string $submissionId, ActionType $actionType): bool;

    /**
     * Aggregates per-platform rows into one status:
     * `completed` > `failed` > `processing` > `pending` > `null` (no rows).
     * intentional: one platform's success counts as completed, so another
     * platform's failure never blocks staff.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function findActionStatus(string $submissionId, ActionType $actionType): ?ActionStatus;
}
