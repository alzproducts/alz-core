<?php

declare(strict_types=1);

namespace App\Domain\Shared\Validation\Contracts;

use App\Domain\Exceptions\ValidationFailedException;

interface DescribableValidationResultInterface
{
    public function passed(): bool;

    public function failed(): bool;

    public function reason(): string;

    /**
     * @return array<string, mixed>
     */
    public function context(): array;

    /**
     * @throws ValidationFailedException
     */
    public function orFail(): void;
}
