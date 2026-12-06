<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\Results\SaveManyResult;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

/**
 * @template T of object
 */
interface RepositoryWriteInterface
{
    /**
     * @param T $entity
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function save(object $entity): void;

    /**
     * @param list<T> $entities
     *
     * @throws ExternalServiceUnavailableException
     */
    public function saveMany(array $entities): SaveManyResult;
}
