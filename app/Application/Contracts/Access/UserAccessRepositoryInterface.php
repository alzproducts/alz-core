<?php

declare(strict_types=1);

namespace App\Application\Contracts\Access;

use App\Domain\Access\ValueObjects\UserAccess;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Guid;

interface UserAccessRepositoryInterface
{
    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function accessForUser(Guid $userId): UserAccess;
}
