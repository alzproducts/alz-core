<?php

declare(strict_types=1);

namespace Tests\Advanced\ContactForms;

use App\Application\ContactSubmission\DTOs\ActionClaimDTO;
use App\Application\Enums\ClaimedWrite;
use App\Domain\ContactSubmission\Enums\ActionStatus;

/**
 * One row of the action table, with the claim, complete, fail, return and release rules of EloquentContactSubmissionActionRepository.
 */
final class ContactActionRow
{
    private const int EARLY_CLAIM_SECONDS = 5;

    private ActionStatus $status = ActionStatus::Pending;

    private int $attempts = 0;

    private ?string $claimToken = null;

    private ?string $externalId = null;

    private int $processingStartedAt = 0;

    private int $dueAt;

    public function __construct(
        private readonly int $createdAt,
    ) {
        $this->dueAt = $createdAt;
    }

    public function status(): ActionStatus
    {
        return $this->status;
    }

    public function externalId(): ?string
    {
        return $this->externalId;
    }

    public function dueAt(): int
    {
        return $this->dueAt;
    }

    public function claim(string $token, int $now): ?ActionClaimDTO
    {
        if ($this->status !== ActionStatus::Pending || $this->dueAt > $now + self::EARLY_CLAIM_SECONDS) {
            return null;
        }

        $this->status = ActionStatus::Processing;
        $this->attempts++;
        $this->claimToken = $token;
        $this->processingStartedAt = $now;

        return new ActionClaimDTO($token, $this->attempts, $this->externalId, SimulatedClock::dateAt($this->createdAt));
    }

    public function complete(string $token, ?string $externalId): ClaimedWrite
    {
        return $this->endClaim($token, ActionStatus::Completed, externalId: $externalId);
    }

    public function fail(string $token): ClaimedWrite
    {
        return $this->endClaim($token, ActionStatus::Failed);
    }

    public function returnToPending(string $token, int $dueAt): ClaimedWrite
    {
        return $this->endClaim($token, ActionStatus::Pending, dueAt: $dueAt);
    }

    public function release(int $claimedBefore, int $now): bool
    {
        if ($this->status !== ActionStatus::Processing || $this->processingStartedAt >= $claimedBefore) {
            return false;
        }

        $this->status = ActionStatus::Pending;
        $this->claimToken = null;
        $this->dueAt = $now;

        return true;
    }

    private function endClaim(string $token, ActionStatus $status, ?string $externalId = null, ?int $dueAt = null): ClaimedWrite
    {
        if ($this->status !== ActionStatus::Processing || $this->claimToken !== $token) {
            return ClaimedWrite::ClaimLost;
        }

        $this->status = $status;
        $this->claimToken = null;
        $this->externalId = $externalId ?? $this->externalId;
        $this->dueAt = $dueAt ?? $this->dueAt;

        return ClaimedWrite::Written;
    }
}
