<?php

declare(strict_types=1);

namespace App\Application\ClickUp\UseCases;

use App\Application\Contracts\Access\UserApiKeyRepositoryInterface;
use App\Application\Contracts\ClickUp\TasksClientInterface;
use App\Domain\Access\Enums\ThirdPartyService;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\CorruptApiKeyException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\MissingApiKeyException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Guid;
use Psr\Log\LoggerInterface;

final readonly class CompleteClickUpTaskUseCase
{
    public function __construct(
        private UserApiKeyRepositoryInterface $repository,
        private TasksClientInterface $tasksClient,
        private string $completeStatus,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws MissingApiKeyException
     * @throws ResourceNotFoundException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws CorruptApiKeyException
     */
    public function execute(Guid $userId, string $taskId): void
    {
        $this->logger->info('ClickUp task completion initiated', [
            'user_id' => $userId->value,
            'task_id' => $taskId,
        ]);

        $token = $this->repository->tokenForUser($userId, ThirdPartyService::ClickUp);
        if ($token === null) {
            throw new MissingApiKeyException(ThirdPartyService::ClickUp);
        }

        $this->tasksClient->updateStatus($token, $taskId, $this->completeStatus);

        $this->logger->info('ClickUp task marked complete', [
            'user_id' => $userId->value,
            'task_id' => $taskId,
        ]);
    }
}
