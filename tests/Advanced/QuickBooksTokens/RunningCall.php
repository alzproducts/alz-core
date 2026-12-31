<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksTokens;

/**
 * One call under way, and what the stores held when it began, or when its wait for the lock ended.
 */
final class RunningCall
{
    /** Requests this call sent to Intuit's token endpoint to refresh. */
    public int $refreshes = 0;

    /** Every request this call sent to Intuit. */
    public int $requests = 0;

    public bool $foundTokenCached = false;

    public ?string $storedRefreshToken = null;

    public function __construct(
        public readonly TokenAction $action,
        public readonly ?StepFault $fault,
    ) {}

    public function meets(StepFault $fault): bool
    {
        return $this->fault === $fault;
    }
}
