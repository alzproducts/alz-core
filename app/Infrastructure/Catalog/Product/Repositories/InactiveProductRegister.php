<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Repositories;

use App\Application\Contracts\DatabaseGatewayInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use Carbon\CarbonImmutable;

/**
 * Since when each inactive or deleted product has been so.
 */
final readonly class InactiveProductRegister
{
    private const string ADD_SQL = <<<'SQL'
        INSERT INTO catalog.inactive_products (product_external_id, inactive_since)
        SELECT unnest(?::integer[]), ?
        ON CONFLICT (product_external_id) DO NOTHING
        SQL;

    private const string REMOVE_SQL = 'DELETE FROM catalog.inactive_products WHERE product_external_id = ?';

    public function __construct(
        private DatabaseGatewayInterface $databaseGateway,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordSynced(int $productId, bool $isActive): void
    {
        if ($isActive) {
            $this->databaseGateway->runSql(self::REMOVE_SQL, [$productId]);
        } else {
            $this->add([$productId]);
        }
    }

    /**
     * @param list<int> $productIds
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordDeleted(array $productIds): void
    {
        $this->add($productIds);
    }

    /**
     * Keeps the date of a product that already has one.
     *
     * @param list<int> $productIds
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function add(array $productIds): void
    {
        $this->databaseGateway->runSql(self::ADD_SQL, ['{' . \implode(',', $productIds) . '}', CarbonImmutable::now()->toIso8601String()]);
    }
}
