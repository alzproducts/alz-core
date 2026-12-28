<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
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
     * @throws DatabaseExceptionInterface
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
     * @throws DatabaseExceptionInterface
     */
    public function transact(Closure $operation, int $attempts = 1): mixed;

    /**
     * @param list<scalar|null> $bindings
     *
     * @throws DatabaseExceptionInterface
     */
    public function runSql(string $sql, array $bindings = []): int;
}
