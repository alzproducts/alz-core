<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Api;

use Override;
use Throwable;

final class AuthenticationExpiredException extends PermanentApiFailure
{
    public readonly string $detail;

    public function __construct(
        string $serviceName,
        string $message = 'Authentication failed',
        ?Throwable $previous = null,
    ) {
        $this->detail = $message;
        parent::__construct($serviceName, 'Authentication failed', $previous);
    }

    #[Override]
    public function context(): array
    {
        return [...parent::context(), 'detail' => $this->detail];
    }
}
