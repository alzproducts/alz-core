<?php

declare(strict_types=1);

namespace App\Infrastructure\Access;

use App\Application\Contracts\Access\UserAccessRepositoryInterface;
use App\Domain\Access\ValueObjects\UserAccess;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Guid;
use App\Infrastructure\Persistence\EloquentGateway;
use App\Infrastructure\Persistence\Models\Access\UserProfileViewModel;

final readonly class EloquentUserAccessRepository implements UserAccessRepositoryInterface
{
    public function __construct(
        private EloquentGateway $eloquentGateway,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function accessForUser(Guid $userId): UserAccess
    {
        $profile = $this->eloquentGateway->firstWhereAll(UserProfileViewModel::class, ['id' => $userId->value]);

        return $profile === null
            ? UserAccess::none()
            : new UserAccess(isApproved: $profile->is_approved, roleName: $profile->role_name);
    }
}
