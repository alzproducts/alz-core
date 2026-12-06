<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

interface DatabaseConnectivityInterface
{
    /**
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     * @throws DatabaseOperationFailedException
     */
    public function verifyConnectivity(?string $connection = null): void;
}
