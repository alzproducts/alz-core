<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksTokens;

/**
 * One call under way, and what the stores held when it began, or when its wait for the lock ended.
 */
final class RunningCall
{
    /** Requests this call sent to Intuit's token endpoint to refresh. */
    public private(set) int $refreshes = 0;

    /** Every request this call sent to Intuit. */
    public private(set) int $requests = 0;

    /** The call changed the stored refresh token before it asked for the lock. */
    public private(set) bool $changedStoreBeforeLock = false;

    public private(set) bool $foundTokenCached = false;

    public private(set) ?string $storedRefreshToken = null;

    public function __construct(
        public readonly TokenAction $action,
        public readonly ?StepFault $fault,
    ) {}

    public function noteStores(bool $tokenCached, ?string $refreshToken): void
    {
        $this->foundTokenCached = $tokenCached;
        $this->storedRefreshToken = $refreshToken;
    }

    public function noteStoreBeforeLock(?string $refreshToken): void
    {
        $this->changedStoreBeforeLock = $this->changedStoreBeforeLock || $refreshToken !== $this->storedRefreshToken;
    }

    public function countRequest(): void
    {
        ++$this->requests;
    }

    public function countRefresh(): void
    {
        ++$this->refreshes;
    }

    public function meets(StepFault $fault): bool
    {
        return $this->fault === $fault;
    }
}
