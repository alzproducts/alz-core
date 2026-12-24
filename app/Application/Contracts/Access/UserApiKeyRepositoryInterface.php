<?php

declare(strict_types=1);

namespace App\Application\Contracts\Access;

use App\Application\ClickUp\Results\UserApiKeyMetaResult;
use App\Domain\Access\Enums\ThirdPartyService;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\CorruptApiKeyException;
use App\Domain\Exceptions\Api\KeyEncryptionFailedException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\Guid;

interface UserApiKeyRepositoryInterface
{
    /**
     * @throws DatabaseExceptionInterface
     * @throws CorruptApiKeyException
     */
    public function tokenForUser(Guid $userId, ThirdPartyService $service): ?ApiKeyToken;

    /**
     * @throws DatabaseExceptionInterface
     * @throws CorruptApiKeyException
     */
    public function metaForUser(Guid $userId, ThirdPartyService $service): UserApiKeyMetaResult;

    /**
     * @throws DatabaseExceptionInterface
     * @throws KeyEncryptionFailedException
     */
    public function save(Guid $userId, ThirdPartyService $service, ApiKeyToken $token): void;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function delete(Guid $userId, ThirdPartyService $service): void;
}
