<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Api;

use App\Domain\Exceptions\AbstractDomainException;
use Override;
use Throwable;

abstract class AbstractApiException extends AbstractDomainException
{
    public function __construct(
        public readonly string $serviceName,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    #[Override]
    public function context(): array
    {
        return ['service_name' => $this->serviceName];
    }
}
