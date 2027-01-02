<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Repositories;

use App\Application\Contracts\DatabaseGatewayInterface;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Infrastructure\Persistence\EloquentGateway;
use App\Infrastructure\Shopwired\Models\DeletedOrderLogModel;

/**
 * The orders deleted in ShopWired, which no save may bring back.
 */
final readonly class DeletedOrderRegister
{
    private const string LOCK_KEY_PREFIX = 'shopwired.deleted_orders:';

    public function __construct(
        private EloquentGateway $eloquentGateway,
        private DatabaseGatewayInterface $databaseGateway,
    ) {}

    /**
     * Until the caller's transaction ends, the order cannot be both saved and deleted.
     *
     * @throws DatabaseExceptionInterface
     */
    public function lockOrder(int $orderId): void
    {
        $this->databaseGateway->runSql('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [self::LOCK_KEY_PREFIX . $orderId]);
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    public function add(int $orderId): void
    {
        $this->eloquentGateway->insertOrIgnore(DeletedOrderLogModel::class, ['external_id' => $orderId]);
    }

    /**
     * @throws DatabaseExceptionInterface
     */
    public function contains(int $orderId): bool
    {
        return $this->eloquentGateway->exists(DeletedOrderLogModel::class, 'external_id', $orderId);
    }
}
