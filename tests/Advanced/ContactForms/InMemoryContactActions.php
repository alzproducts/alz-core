<?php

declare(strict_types=1);

namespace Tests\Advanced\ContactForms;

use App\Application\ContactSubmission\DTOs\ActionClaimDTO;
use App\Application\Contracts\ContactSubmission\ContactSubmissionActionRepositoryInterface;
use App\Application\Conversion\Enums\AdPlatform;
use App\Application\Enums\ClaimedWrite;
use App\Domain\ContactSubmission\Enums\ActionStatus;
use App\Domain\ContactSubmission\Enums\ActionType;
use App\Domain\Shared\Money\ValueObjects\Money;
use DateTimeImmutable;
use LogicException;
use Override;

final class InMemoryContactActions implements ContactSubmissionActionRepositoryInterface
{
    /**
     * @var array<string, ContactActionRow>
     */
    private array $rows = [];

    private int $claims = 0;

    public function __construct(
        private readonly SimulatedClock $clock,
        private readonly FaultSwitch $faults,
    ) {}

    public function row(string $actionId): ContactActionRow
    {
        return $this->rows[$actionId] ?? throw new LogicException("No action {$actionId}");
    }

    #[Override]
    public function create(string $submissionId, ActionType $actionType, ?AdPlatform $adPlatform = null): string
    {
        $actionId = "action of {$submissionId}";
        $this->rows[$actionId] = new ContactActionRow($this->clock->now());

        return $actionId;
    }

    #[Override]
    public function findActionType(string $actionId): ?ActionType
    {
        return isset($this->rows[$actionId]) ? ActionType::HelpScout : null;
    }

    #[Override]
    public function claim(string $actionId): ?ActionClaimDTO
    {
        return $this->row($actionId)->claim('claim ' . ++$this->claims, $this->clock->now());
    }

    #[Override]
    public function completeClaim(string $actionId, string $claimToken, ?string $externalId): ClaimedWrite
    {
        $this->faults->dieAt(Fault::WorkerDiesBeforeSave);
        $written = $this->row($actionId)->complete($claimToken, $externalId);
        $this->faults->dieAt(Fault::WorkerDiesAfterSave);

        return $written;
    }

    #[Override]
    public function failClaim(string $actionId, string $claimToken, string $errorMessage): ClaimedWrite
    {
        $this->faults->dieAt(Fault::WorkerDiesBeforeSave);

        // intentional: no death after this save. The failure report follows it and nothing resends one lost in between.
        return $this->row($actionId)->fail($claimToken);
    }

    #[Override]
    public function returnToPending(string $actionId, string $claimToken, int $delaySeconds): ClaimedWrite
    {
        return $this->row($actionId)->returnToPending($claimToken, $this->clock->now() + $delaySeconds);
    }

    #[Override]
    public function releaseExpiredLease(string $actionId, DateTimeImmutable $claimedBefore): bool
    {
        return $this->row($actionId)->release($claimedBefore->getTimestamp(), $this->clock->now());
    }

    #[Override]
    public function createQuoteAction(string $submissionId, AdPlatform $platform, Money $value, DateTimeImmutable $convertedAt): string
    {
        throw self::unused(__FUNCTION__);
    }

    #[Override]
    public function failUnclaimed(string $actionId, string $errorMessage): bool
    {
        throw self::unused(__FUNCTION__);
    }

    #[Override]
    public function findExpiredLeases(DateTimeImmutable $claimedBefore): array
    {
        throw self::unused(__FUNCTION__);
    }

    #[Override]
    public function findOverduePending(DateTimeImmutable $dueBefore): array
    {
        throw self::unused(__FUNCTION__);
    }

    #[Override]
    public function deferOverduePending(string $actionId, DateTimeImmutable $dueBefore): bool
    {
        throw self::unused(__FUNCTION__);
    }

    #[Override]
    public function getStatus(string $actionId): ?ActionStatus
    {
        throw self::unused(__FUNCTION__);
    }

    #[Override]
    public function hasCompletedAction(string $submissionId, ActionType $actionType): bool
    {
        throw self::unused(__FUNCTION__);
    }

    #[Override]
    public function findActionStatus(string $submissionId, ActionType $actionType): ?ActionStatus
    {
        throw self::unused(__FUNCTION__);
    }

    private static function unused(string $method): LogicException
    {
        return new LogicException("Processing a contact form does not use {$method}");
    }
}
