<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Repositories;

use App\Application\Catalog\DTOs\ProductImageRemovalDTO;
use App\Application\Catalog\DTOs\StaleProductImageDTO;
use App\Application\Catalog\Enums\ProductImageStep;
use App\Application\Contracts\Catalog\ProductImageRemovalRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\Product\Mappers\ProductImageRemovalModelMapper;
use App\Infrastructure\Catalog\Product\Models\ProductImageModel;
use App\Infrastructure\Catalog\Product\Models\ProductImageRemovalModel;
use App\Infrastructure\Catalog\Product\Models\ProductImageUploadModel;
use App\Infrastructure\Catalog\Product\Models\ProductViewModel;
use App\Infrastructure\Persistence\EloquentGateway;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;

final readonly class EloquentProductImageRemovalRepository implements ProductImageRemovalRepositoryInterface
{
    public function __construct(
        private EloquentGateway $eloquentGateway,
        private RetiredProductImageRegister $retiredImages,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function markRemoved(Uuid $imageId, IntId $productId): void
    {
        $this->eloquentGateway->transact(function () use ($imageId, $productId): void {
            $this->retiredImages->lockProduct($productId);
            $image = ProductImageModel::query()
                ->whereKey($imageId->value)
                ->where('product_external_id', $productId->value)
                ->whereNull('removed_at')
                ->lockForUpdate()
                ->first() ?? throw new RecordNotFoundException('Product image', $imageId->value);

            $image->update(['removed_at' => CarbonImmutable::now(), 'upload_failure_reason' => null]);
            if ($image->shopwired_image_id !== null) {
                $this->retiredImages->add($productId, $image->shopwired_image_id);
            }
            ProductImageRemovalModel::query()->create(['product_image_id' => $image->id]);
        });
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function isWaiting(Uuid $imageId): bool
    {
        return $this->eloquentGateway->query(static fn(): bool => ProductImageRemovalModel::query()
            ->where('product_image_id', $imageId->value)
            ->whereNull('shopwired_image_ids')
            ->exists());
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function shopwiredImageIds(Uuid $imageId): array
    {
        return $this->eloquentGateway->query(static function () use ($imageId): array {
            /** @var list<int|null> $ids */
            $ids = [
                ProductImageModel::query()->whereKey($imageId->value)->value('shopwired_image_id'),
                ProductImageUploadModel::query()->where('product_image_id', $imageId->value)->value('replaced_shopwired_image_id'),
            ];

            return \array_values(\array_filter($ids, static fn(?int $id): bool => $id !== null));
        });
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function started(IntId $productId, ?Uuid $wantedId): array
    {
        return $this->eloquentGateway->query(static fn(): array => \array_values(
            ProductImageRemovalModel::query()
                ->with('image')
                ->whereNotNull('shopwired_image_ids')
                ->whereHas('image', static fn(Builder $image): Builder => $image
                    ->where('product_external_id', $productId->value)
                    ->where(static fn(Builder $wanted): Builder => $wanted
                        ->whereNull('upload_failure_reason')
                        ->orWhere('id', $wantedId?->value)))
                ->orderBy('created_at')
                ->get()
                ->map(ProductImageRemovalModelMapper::toDto(...))
                ->all(),
        ));
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordStarted(ProductImageRemovalDTO $removal): void
    {
        $this->eloquentGateway->transact(function () use ($removal): void {
            $this->retiredImages->lockProduct($removal->productId);
            foreach ($removal->shopwiredImageIds as $shopwiredImageId) {
                $this->retiredImages->add($removal->productId, $shopwiredImageId);
            }
            ProductImageRemovalModel::query()
                ->where('product_image_id', $removal->imageId->value)
                ->first()
                ?->update(ProductImageRemovalModelMapper::toStartedAttributes($removal));
        });
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordFinished(Uuid $imageId): void
    {
        $this->eloquentGateway->transact(static function () use ($imageId): void {
            ProductImageUploadModel::query()->where('product_image_id', $imageId->value)->delete();
            ProductImageRemovalModel::query()->where('product_image_id', $imageId->value)->delete();
            ProductImageModel::query()->whereKey($imageId->value)->update(['upload_failure_reason' => null]);
        });
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function putBack(Uuid $imageId, string $reason): void
    {
        $this->eloquentGateway->transact(function () use ($imageId, $reason): void {
            $image = ProductImageModel::query()->find($imageId->value);
            if ($image === null) {
                return;
            }
            if ($image->shopwired_image_id !== null) {
                $this->retiredImages->remove(IntId::from($image->product_external_id), $image->shopwired_image_id);
            }
            $image->update(['removed_at' => null, 'upload_failure_reason' => $reason]);
            ProductImageRemovalModel::query()->where('product_image_id', $image->id)->delete();
        });
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function openSince(DateTimeImmutable $before): array
    {
        return $this->eloquentGateway->query(static fn(): array => \array_values(
            ProductImageRemovalModel::query()
                ->with('image')
                ->where('created_at', '<=', $before)
                ->whereHas('image', static fn(Builder $image): Builder => $image
                    ->whereNull('upload_failure_reason')
                    ->whereIn('product_external_id', ProductViewModel::query()->select('external_id')))
                ->orderBy('created_at')
                ->get()
                ->map(static fn(ProductImageRemovalModel $removal): StaleProductImageDTO => new StaleProductImageDTO(
                    imageId: new Uuid($removal->product_image_id),
                    productId: IntId::from($removal->image->product_external_id),
                    missingStep: ProductImageStep::RemoveFromShopwired,
                ))
                ->all(),
        ));
    }
}
