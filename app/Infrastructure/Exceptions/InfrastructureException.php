<?php

declare(strict_types=1);

namespace App\Infrastructure\Exceptions;

use App\Domain\Exceptions\Contracts\ContextualExceptionInterface;
use RuntimeException;

abstract class InfrastructureException extends RuntimeException implements ContextualExceptionInterface
{
    /**
     * Dynamic data (IDs, names) goes here, never in the message, so Sentry groups events by message.
     *
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return [];
    }
}
