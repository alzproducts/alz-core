<?php

declare(strict_types=1);

namespace App\Application\Contracts\Access;

use App\Domain\Access\ValueObjects\UserAccess;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\Guid;

interface UserAccessRepositoryInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function accessForUser(Guid $userId): UserAccess;
}
