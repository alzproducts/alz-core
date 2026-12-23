<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Repositories;

use App\Application\Catalog\Commands\AddProductImageMasterCommand;
use App\Application\Contracts\Catalog\ProductImageRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\Product\Mappers\ProductImageMasterModelMapper;
use App\Infrastructure\Catalog\Product\Mappers\ProductImageModelMapper;
use App\Infrastructure\Catalog\Product\Models\ProductImageMasterModel;
use App\Infrastructure\Catalog\Product\Models\ProductImageModel;
use App\Infrastructure\Persistence\EloquentGateway;
use Carbon\CarbonImmutable;

final readonly class EloquentProductImageRepository implements ProductImageRepositoryInterface
{
    public function __construct(
        private EloquentGateway $eloquentGateway,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordAssociated(IntId $productId, array $images): void
    {
        $associatedAt = CarbonImmutable::now();
        $rows = [];

        // intentional: keyed by image ID, because Postgres refuses an upsert that names the same row twice.
        foreach ($images as $image) {
            $rows[$image->id] = [
                'product_external_id' => $productId->value,
                'shopwired_image_id' => $image->id,
                'last_associated_at' => $associatedAt,
                ...ProductImageModelMapper::toModelAttributes($image),
            ];
        }

        $this->eloquentGateway->upsertMany(
            modelClass: ProductImageModel::class,
            rows: \array_values($rows),
            uniqueBy: ['product_external_id', 'shopwired_image_id'],
            update: ['shopwired_url', 'position', 'last_associated_at', 'updated_at'],
        );
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function nextMasterVersion(Uuid $imageId): int
    {
        return $this->eloquentGateway->query(static function () use ($imageId): int {
            /** @var int|null $current */
            $current = ProductImageMasterModel::query()
                ->where('product_image_id', $imageId->value)
                ->max('version');

            return ($current ?? 0) + 1;
        });
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function addMaster(AddProductImageMasterCommand $command): void
    {
        $this->eloquentGateway->insertOne(ProductImageMasterModel::class, [
            'product_image_id' => $command->imageId->value,
            ...ProductImageMasterModelMapper::toModelAttributes($command),
        ]);
    }
}
