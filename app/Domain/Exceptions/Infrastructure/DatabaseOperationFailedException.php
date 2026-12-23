<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Infrastructure;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use Override;
use Throwable;

final class DatabaseOperationFailedException extends AbstractInfrastructureException implements DatabaseExceptionInterface
{
    public function __construct(
        public readonly string $operation,
        public readonly string $reason,
        ?Throwable $previous = null,
    ) {
        parent::__construct('Database operation failed', 0, $previous);
    }

    #[Override]
    public function context(): array
    {
        return ['operation' => $this->operation, 'reason' => $this->reason];
    }
}
