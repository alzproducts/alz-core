<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use Override;
use Throwable;

final class ValidationFailedException extends AbstractDomainException
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        public readonly string $reason,
        public readonly array $context = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct('Validation failed.', previous: $previous);
    }

    public function reason(): string
    {
        return $this->reason;
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function context(): array
    {
        return [...parent::context(), 'reason' => $this->reason, ...$this->context];
    }
}
