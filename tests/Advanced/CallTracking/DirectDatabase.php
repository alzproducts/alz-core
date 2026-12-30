<?php

declare(strict_types=1);

namespace Tests\Advanced\CallTracking;

use App\Application\Contracts\DatabaseGatewayInterface;
use Closure;
use LogicException;
use Override;

/**
 * Runs each operation at once: one request at a time needs no transaction.
 */
final class DirectDatabase implements DatabaseGatewayInterface
{
    #[Override]
    public function query(Closure $operation): mixed
    {
        return $operation();
    }

    #[Override]
    public function transact(Closure $operation, int $attempts = 1): mixed
    {
        return $operation();
    }

    #[Override]
    public function runSql(string $sql, array $bindings = []): int
    {
        throw new LogicException('Assigning a tracking number runs no SQL of its own');
    }
}
