<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Api;

use Override;
use Throwable;

final class ExternalServiceUnavailableException extends TransientApiFailure
{
    /** True when one of our own request limiters refused the call, so the service itself did not fail. */
    public readonly bool $refusedByOwnLimiter;

    public function __construct(
        string $serviceName,
        ?int $retryAfter = null,
        ?Throwable $previous = null,
        bool $refusedByOwnLimiter = false,
    ) {
        parent::__construct(
            $serviceName,
            $retryAfter,
            'External service unavailable',
            $previous,
        );

        $this->refusedByOwnLimiter = $refusedByOwnLimiter || ($previous instanceof self && $previous->refusedByOwnLimiter);
    }

    #[Override]
    public function context(): array
    {
        return $this->refusedByOwnLimiter
            ? [...parent::context(), 'refused_by_own_limiter' => true]
            : parent::context();
    }
}
