<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Repositories;

use App\Application\Contracts\DatabaseGatewayInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Catalog\Product\Mappers\RetiredProductImageModelMapper;
use App\Infrastructure\Catalog\Product\Models\RetiredProductImageModel;
use App\Infrastructure\Persistence\EloquentGateway;

/**
 * The ShopWired image IDs that alz-core replaced or removed.
 */
final readonly class RetiredProductImageRegister
{
    private const string LOCK_KEY_PREFIX = 'catalog.product_images:';

    public function __construct(
        private EloquentGateway $eloquentGateway,
        private DatabaseGatewayInterface $databaseGateway,
    ) {}

    /**
     * Until the caller's transaction ends, no sync can give a record to an ID that is being retired or saved.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function lockProduct(IntId $productId): void
    {
        $this->databaseGateway->runSql('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [self::LOCK_KEY_PREFIX . $productId->value]);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function add(IntId $productId, int $shopwiredImageId): void
    {
        $this->eloquentGateway->insertOrIgnore(
            RetiredProductImageModel::class,
            RetiredProductImageModelMapper::toModelAttributes($productId, $shopwiredImageId),
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function remove(IntId $productId, int $shopwiredImageId): void
    {
        $this->eloquentGateway->query(static fn(): mixed => RetiredProductImageModel::query()
            ->where('product_external_id', $productId->value)
            ->where('shopwired_image_id', $shopwiredImageId)
            ->delete());
    }

    /**
     * @return list<int>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function shopwiredImageIds(IntId $productId): array
    {
        return $this->eloquentGateway->query(static function () use ($productId): array {
            /** @var list<int> */
            return RetiredProductImageModel::query()
                ->where('product_external_id', $productId->value)
                ->pluck('shopwired_image_id')
                ->all();
        });
    }
}
