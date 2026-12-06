<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Infrastructure;

use Override;
use Throwable;

final class LockAcquisitionException extends AbstractInfrastructureException
{
    public function __construct(
        public readonly string $lockName,
        public readonly int $timeoutSeconds,
        ?Throwable $previous = null,
    ) {
        parent::__construct('Failed to acquire lock', previous: $previous);
    }

    #[Override]
    public function context(): array
    {
        return [
            'lock_name' => $this->lockName,
            'timeout_seconds' => $this->timeoutSeconds,
        ];
    }
}
