<?php

declare(strict_types=1);

namespace App\Infrastructure\Exceptions;

use RuntimeException;

abstract class InfrastructureException extends RuntimeException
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
