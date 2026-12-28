<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\ContactSubmission\DTOs\ActionClaimDTO;
use App\Application\Enums\ClaimedWrite;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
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
     * @throws DatabaseExceptionInterface
     */
    public function claim(string $actionId): ?ActionClaimDTO;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function completeClaim(string $actionId, string $claimToken, ?string $externalId): ClaimedWrite;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function failClaim(string $actionId, string $claimToken, string $errorMessage): ClaimedWrite;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function returnToPending(string $actionId, string $claimToken, int $delaySeconds): ClaimedWrite;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function failUnclaimed(string $actionId, string $errorMessage): bool;

    /**
     * @return list<T>
     *
     * @throws DatabaseExceptionInterface
     */
    public function findExpiredLeases(DateTimeImmutable $claimedBefore): array;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function releaseExpiredLease(string $actionId, DateTimeImmutable $claimedBefore): bool;

    /**
     * @return list<T>
     *
     * @throws DatabaseExceptionInterface
     */
    public function findOverduePending(DateTimeImmutable $dueBefore): array;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function deferOverduePending(string $actionId, DateTimeImmutable $dueBefore): bool;
}
