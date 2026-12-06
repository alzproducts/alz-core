<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Api;

use Override;
use Throwable;

abstract class TransientApiFailure extends AbstractApiException
{
    public function __construct(
        string $serviceName,
        public readonly ?int $retryAfter = null,
        string $message = 'External service unavailable',
        ?Throwable $previous = null,
    ) {
        parent::__construct($serviceName, $message, $previous);
    }

    #[Override]
    public function context(): array
    {
        return \array_filter(
            [...parent::context(), 'retry_after' => $this->retryAfter],
            static fn(mixed $value): bool => $value !== null,
        );
    }
}
