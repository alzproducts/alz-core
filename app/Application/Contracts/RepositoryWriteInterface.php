<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Application\Results\SaveManyResult;
use App\Domain\Exceptions\Api\DatabaseUnavailableException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

/**
 * @template T of object
 */
interface RepositoryWriteInterface
{
    /**
     * @param T $entity
     *
     * @throws DatabaseExceptionInterface
     */
    public function save(object $entity): void;

    /**
     * @param list<T> $entities
     *
     * @throws DatabaseUnavailableException
     */
    public function saveMany(array $entities): SaveManyResult;
}
