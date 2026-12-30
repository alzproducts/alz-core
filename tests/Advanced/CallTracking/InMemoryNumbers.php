<?php

declare(strict_types=1);

namespace Tests\Advanced\CallTracking;

use App\Application\Contracts\Conversion\CallTracking\CallTrackingNumberRepositoryInterface;
use App\Domain\Conversion\CallTracking\ValueObjects\PhoneNumberE164;
use Override;

/**
 * The pool of tracking numbers and the counter that rotates through it.
 */
final class InMemoryNumbers implements CallTrackingNumberRepositoryInterface
{
    /**
     * @param list<string> $pool
     */
    public function __construct(
        private readonly array $pool,
        private int $counter,
    ) {}

    #[Override]
    public function findAllActive(): array
    {
        return \array_map(PhoneNumberE164::from(...), $this->pool);
    }

    #[Override]
    public function incrementAndGetCounterAtomically(): int
    {
        return ++$this->counter;
    }
}
