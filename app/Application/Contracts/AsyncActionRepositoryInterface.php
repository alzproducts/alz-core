<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use BackedEnum;
use DateTimeImmutable;

/**
 * @template TStatus of \BackedEnum
 */
interface AsyncActionRepositoryInterface
{
    /**
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     */
    public function markProcessing(string $actionId): void;

    /**
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     */
    public function markCompleted(string $actionId, ?string $externalId): void;

    /**
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     */
    public function markFailed(string $actionId, string $errorMessage): void;

    /**
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     */
    public function incrementAttempts(string $actionId): void;

    /**
     * @return array<int, array{action_id: string, parent_id: string}>
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function findStaleProcessing(DateTimeImmutable $threshold): array;

    /**
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     */
    public function resetToPending(string $actionId): void;

    /**
     * @return TStatus|null
     *
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function getStatus(string $actionId): ?BackedEnum;
}
