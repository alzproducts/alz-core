<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Repositories;

use App\Application\Catalog\Commands\AddProductImageMasterCommand;
use App\Application\Catalog\Commands\RecordProductImageShopCopyCommand;
use App\Application\Catalog\DTOs\ProductImageMasterDTO;
use App\Application\Contracts\Catalog\ProductImageRepositoryInterface;
use App\Domain\Catalog\Product\ValueObjects\ProductImage;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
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
use Illuminate\Support\Str;

final readonly class EloquentProductImageRepository implements ProductImageRepositoryInterface
{
    public function __construct(
        private EloquentGateway $eloquentGateway,
        private RetiredProductImageRegister $retiredImages,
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
        $this->eloquentGateway->transact(function () use ($productId, $images): void {
            $this->retiredImages->lockProduct($productId);

            $this->eloquentGateway->upsertMany(
                modelClass: ProductImageModel::class,
                rows: self::associatedRows($productId, $images, $this->retiredImages->shopwiredImageIds($productId)),
                uniqueBy: ['product_external_id', 'shopwired_image_id'],
                update: ['shopwired_url', 'position', 'alt_text', 'last_associated_at', 'awaits_sync', 'updated_at'],
            );
        });
    }

    public function newId(): Uuid
    {
        return new Uuid(Str::uuid7()->toString());
    }

    /**
     * @param list<ProductImage> $images
     * @param list<int> $retiredIds
     *
     * @return list<array<string, mixed>>
     */
    private static function associatedRows(IntId $productId, array $images, array $retiredIds): array
    {
        $associatedAt = CarbonImmutable::now();
        $rows = [];

        // intentional: keyed by image ID, because Postgres refuses an upsert that names the same row twice.
        foreach ($images as $image) {
            $rows[$image->id] = [
                'product_external_id' => $productId->value,
                'shopwired_image_id' => $image->id,
                'last_associated_at' => $associatedAt,
                'awaits_sync' => false,
                ...ProductImageModelMapper::toModelAttributes($image),
            ];
        }

        return \array_values(\array_diff_key($rows, \array_flip($retiredIds)));
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function lockOrCreate(Uuid $imageId, IntId $productId): void
    {
        $this->eloquentGateway->insertOrIgnore(ProductImageModel::class, [
            'id' => $imageId->value,
            'product_external_id' => $productId->value,
        ]);

        $this->lock($imageId, $productId);
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function lock(Uuid $imageId, IntId $productId): void
    {
        $locked = $this->eloquentGateway->query(
            static fn(): ?ProductImageModel => ProductImageModel::query()
                ->whereKey($imageId->value)
                ->where('product_external_id', $productId->value)
                ->whereNull('removed_at')
                ->lockForUpdate()
                ->first(),
        );

        if ($locked === null) {
            throw new RecordNotFoundException('Product image', $imageId->value);
        }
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
        // intentional: an earlier master failed, not this one.
        $this->setFailureReason($command->imageId, null);
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function currentMaster(Uuid $imageId): ProductImageMasterDTO
    {
        $master = $this->eloquentGateway->query(
            static fn(): ?ProductImageMasterModel => ProductImageMasterModel::query()
                ->where('product_image_id', $imageId->value)
                ->orderByDesc('version')
                ->first(),
        );

        if ($master === null) {
            throw new RecordNotFoundException('Product image master', $imageId->value);
        }

        return ProductImageMasterModelMapper::toDto($master);
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordShopCopy(RecordProductImageShopCopyCommand $command): void
    {
        $updated = $this->eloquentGateway->updateWhere(
            modelClass: ProductImageModel::class,
            column: 'id',
            value: $command->imageId->value,
            data: ProductImageModelMapper::toShopCopyAttributes($command),
        );

        if ($updated === 0) {
            throw new RecordNotFoundException('Product image', $command->imageId->value);
        }
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordShopCopyFailure(Uuid $imageId, string $reason): void
    {
        $this->setFailureReason($imageId, $reason);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function setFailureReason(Uuid $imageId, ?string $reason): void
    {
        $this->eloquentGateway->updateWhere(
            modelClass: ProductImageModel::class,
            column: 'id',
            value: $imageId->value,
            data: ['upload_failure_reason' => $reason, 'import_failed_at' => null, 'removal_failure_reason' => null],
        );
    }
}
