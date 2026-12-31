<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Api;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use Throwable;

final class DatabaseUnavailableException extends ExternalServiceUnavailableException implements DatabaseExceptionInterface
{
    private const string SERVICE_NAME = 'Database';

    public function __construct(?int $retryAfter = null, ?Throwable $previous = null)
    {
        parent::__construct(self::SERVICE_NAME, $retryAfter, $previous);
    }
}
