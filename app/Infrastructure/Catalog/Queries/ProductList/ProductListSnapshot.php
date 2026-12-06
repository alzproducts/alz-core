<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Queries\ProductList;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Database\DatabaseGateway;
use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Webmozart\Assert\Assert;

final readonly class ProductListSnapshot
{
    private function __construct(
        private ConnectionInterface $connection,
    ) {}

    /**
     * Inside an already-open transaction the reads run at its level: Postgres rejects
     * SET TRANSACTION once the transaction has run a query (SQLSTATE 25001).
     *
     * @template T
     *
     * @param Closure(self): T $reads
     *
     * @return T
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public static function read(DatabaseGateway $gateway, Closure $reads): mixed
    {
        $connection = $gateway->connection();
        $snapshot = new self($connection);

        if ($connection->transactionLevel() > 0) {
            return $gateway->query(static fn(): mixed => $reads($snapshot));
        }

        return $gateway->transact(static function () use ($connection, $snapshot, $reads): mixed {
            $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');

            return $reads($snapshot);
        });
    }

    /**
     * @param array{string, list<mixed>} $statement SQL and its bindings
     *
     * @return array<mixed>
     */
    public function select(array $statement): array
    {
        return $this->connection->select($statement[0], $statement[1]);
    }

    public function sharedInputs(): SharedListInputs
    {
        $row = ProductListValue::row($this->connection->selectOne(ProductListSql::sharedInputsStatement()));

        return SharedListInputs::fromJson(ProductListValue::string($row, 'shared_inputs'));
    }

    public function count(Builder $scope): int
    {
        Assert::same($scope->getConnection(), $this->connection, 'A snapshot count must run on the snapshot connection');

        return (clone $scope)->reorder()->count();
    }
}
