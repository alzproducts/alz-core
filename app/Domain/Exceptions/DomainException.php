<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use App\Domain\Exceptions\Contracts\ContextualExceptionInterface;
use RuntimeException;

abstract class DomainException extends RuntimeException implements ContextualExceptionInterface
{
    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return [];
    }
}
