<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Api;

use Throwable;

final class ExternalServiceUnavailableException extends TransientApiFailure
{
    public function __construct(
        string $serviceName,
        ?int $retryAfter = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            $serviceName,
            $retryAfter,
            'External service unavailable',
            $previous,
        );
    }
}
