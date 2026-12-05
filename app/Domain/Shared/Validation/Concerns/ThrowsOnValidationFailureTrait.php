<?php

declare(strict_types=1);

namespace App\Domain\Shared\Validation\Concerns;

use App\Domain\Exceptions\ValidationFailedException;

trait ThrowsOnValidationFailureTrait
{
    abstract public function failed(): bool;

    abstract public function reason(): string;

    /** @return array<string, mixed> */
    abstract public function context(): array;

    /** @throws ValidationFailedException */
    public function orFail(): void
    {
        if ($this->failed()) {
            throw new ValidationFailedException(
                reason: $this->reason(),
                context: $this->context(),
            );
        }
    }
}
