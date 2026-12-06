<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Closure;

interface DatabaseGatewayInterface
{
    /**
     * @template T
     *
     * @param-immediately-invoked-callable $operation
     *
     * @param Closure(): T $operation
     *
     * @phpstan-return T
     *
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     * @throws DatabaseOperationFailedException
     */
    public function query(Closure $operation): mixed;

    /**
     * @template T
     *
     * @param-immediately-invoked-callable $operation
     *
     * @param Closure(): T $operation
     *
     * @phpstan-return T
     *
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     * @throws DatabaseOperationFailedException
     */
    public function transact(Closure $operation, int $attempts = 1): mixed;

    /**
     * @param list<scalar|null> $bindings
     *
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     * @throws DatabaseOperationFailedException
     */
    public function runSql(string $sql, array $bindings = []): int;
}
