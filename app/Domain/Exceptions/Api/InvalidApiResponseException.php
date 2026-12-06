<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Api;

use Override;
use Throwable;

final class InvalidApiResponseException extends PermanentApiFailure
{
    public readonly string $detail;

    public function __construct(
        string $serviceName,
        string $message = 'API response validation failed',
        ?Throwable $previous = null,
    ) {
        $this->detail = $message;
        parent::__construct($serviceName, 'API response validation failed', $previous);
    }

    #[Override]
    public function context(): array
    {
        return [...parent::context(), 'detail' => $this->detail];
    }
}
