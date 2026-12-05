<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use RuntimeException;

abstract class DomainException extends RuntimeException
{
    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return [];
    }
}
