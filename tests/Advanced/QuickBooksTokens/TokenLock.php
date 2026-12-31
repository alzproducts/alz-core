<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksTokens;

use App\Application\Contracts\LockManagerInterface;
use App\Application\Inventory\Enums\LockName;
use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use Closure;
use LogicException;

/**
 * A lock whose wait lets the other call of the step finish first.
 */
final class TokenLock implements LockManagerInterface
{
    /** @var (Closure(): void)|null */
    private ?Closure $holder = null;

    /**
     * @param Closure(): void $whenWaitStarts
     * @param Closure(): void $whenWaitEnds
     * @param Closure(): void $whenReleased
     */
    public function __construct(
        private readonly RunningCalls $calls,
        private readonly Closure $whenWaitStarts,
        private readonly Closure $whenWaitEnds,
        private readonly Closure $whenReleased,
    ) {}

    /**
     * @param (Closure(): void)|null $holder
     */
    public function holdFor(?Closure $holder): void
    {
        $this->holder = $holder;
    }

    public function withLock(string $name, int $timeoutSeconds, int $holdSeconds, Closure $callback): mixed
    {
        if ($name !== LockName::QuickBooksTokenRefresh->value) {
            throw new LogicException("{$name} is not the lock every token call shares");
        }

        ($this->whenWaitStarts)();
        $holder = $this->holder;
        $this->holder = null;
        if ($holder !== null) {
            $holder();
        }

        ($this->whenWaitEnds)();
        if ($this->calls->current()->meets(StepFault::LockMissed)) {
            throw new LockAcquisitionException($name, $timeoutSeconds);
        }

        try {
            return $callback();
        } finally {
            ($this->whenReleased)();
        }
    }
}
