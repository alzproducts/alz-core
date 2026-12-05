<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Api;

use Override;
use Throwable;

final class UnexpectedApiResultException extends PermanentApiFailure
{
    public function __construct(
        string $serviceName,
        public readonly string $reason,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            $serviceName,
            'Unexpected result from external service',
            $previous,
        );
    }

    #[Override]
    public function context(): array
    {
        return [...parent::context(), 'reason' => $this->reason];
    }
}
