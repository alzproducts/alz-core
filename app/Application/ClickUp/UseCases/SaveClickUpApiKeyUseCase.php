<?php

declare(strict_types=1);

namespace App\Application\ClickUp\UseCases;

use App\Application\Contracts\Access\UserApiKeyRepositoryInterface;
use App\Application\Contracts\ClickUp\ClickUpUserCacheInterface;
use App\Application\Contracts\ClickUp\UsersClientInterface;
use App\Domain\Access\Enums\ThirdPartyService;
use App\Domain\Access\ValueObjects\ApiKeyToken;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\KeyEncryptionFailedException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Guid;
use Psr\Log\LoggerInterface;

final readonly class SaveClickUpApiKeyUseCase
{
    public function __construct(
        private UsersClientInterface $usersClient,
        private UserApiKeyRepositoryInterface $repository,
        private ClickUpUserCacheInterface $userCache,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws KeyEncryptionFailedException
     */
    public function execute(Guid $userId, ApiKeyToken $token, bool $dryRun = false): void
    {
        $this->logger->info('ClickUp API key save initiated', ['user_id' => $userId->value, 'dry_run' => $dryRun]);

        $userData = $this->usersClient->getUser($token);

        if ($dryRun) {
            $this->logger->info('ClickUp API key validated (dry run — not persisted)', [
                'user_id' => $userId->value, 'clickup_user_email' => $userData->email,
            ]);

            return;
        }

        $this->repository->save($userId, ThirdPartyService::ClickUp, $token);
        $this->userCache->put($userId, $userData);
        $this->logger->info('ClickUp API key saved and user cache updated', [
            'user_id' => $userId->value, 'clickup_user_email' => $userData->email,
        ]);
    }
}
