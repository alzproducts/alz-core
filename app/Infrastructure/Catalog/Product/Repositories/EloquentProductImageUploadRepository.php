<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Repositories;

use App\Application\Catalog\DTOs\ProductImageShopCopyVersionDTO;
use App\Application\Catalog\DTOs\ProductImageUploadAttemptDTO;
use App\Application\Catalog\DTOs\ProductImageUploadDTO;
use App\Application\Catalog\DTOs\ProductImageUploadSubjectDTO;
use App\Application\Catalog\Enums\ProductImageMasterSource;
use App\Application\Contracts\Catalog\ProductImageUploadRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Catalog\Product\Mappers\ProductImageModelMapper;
use App\Infrastructure\Catalog\Product\Mappers\ProductImageUploadModelMapper;
use App\Infrastructure\Catalog\Product\Models\ProductImageMasterModel;
use App\Infrastructure\Catalog\Product\Models\ProductImageModel;
use App\Infrastructure\Catalog\Product\Models\ProductImageRemovalModel;
use App\Infrastructure\Catalog\Product\Models\ProductImageUploadModel;
use App\Infrastructure\Persistence\EloquentGateway;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final readonly class EloquentProductImageUploadRepository implements ProductImageUploadRepositoryInterface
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
    public function subject(Uuid $imageId): ProductImageUploadSubjectDTO
    {
        [$image, $attempt] = $this->eloquentGateway->query(static fn(): array => [
            ProductImageModel::query()->find($imageId->value),
            ProductImageUploadModel::query()
                ->where('product_image_id', $imageId->value)
                ->whereNull('shopwired_image_id')
                ->first(),
        ]);

        if ($image === null) {
            throw new RecordNotFoundException('Product image', $imageId->value);
        }

        return new ProductImageUploadSubjectDTO(
            imageId: $imageId,
            productId: IntId::from($image->product_external_id),
            shopwiredImageId: $image->shopwired_image_id,
            waitingShopCopy: $this->waitingShopCopy($image),
            attempt: $attempt === null ? null : ProductImageUploadModelMapper::toAttempt($attempt),
            altText: $this->newAltText($image),
        );
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function unfinished(IntId $productId, ?Uuid $wantedId): array
    {
        return $this->eloquentGateway->query(static fn(): array => \array_values(
            ProductImageUploadModel::query()
                ->with('image')
                ->whereNotNull('shopwired_image_id')
                ->whereHas('image', static fn(Builder $image): Builder => $image
                    ->where('product_external_id', $productId->value)
                    ->where(static fn(Builder $wanted): Builder => $wanted
                        ->whereNull('upload_failure_reason')
                        ->orWhere('id', $wantedId?->value)))
                ->orderBy('created_at')
                ->get()
                ->map(ProductImageUploadModelMapper::toUpload(...))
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
    public function recordAttempt(Uuid $imageId, ProductImageUploadAttemptDTO $attempt): void
    {
        $this->eloquentGateway->upsertOne(
            modelClass: ProductImageUploadModel::class,
            attributes: ['product_image_id' => $imageId->value, ...ProductImageUploadModelMapper::toAttemptAttributes($attempt)],
            uniqueBy: ['product_image_id'],
        );
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordUploaded(ProductImageUploadDTO $upload): void
    {
        $this->eloquentGateway->transact(function () use ($upload): void {
            $this->retiredImages->lockProduct($upload->productId);

            if ($upload->replacedImageId !== null) {
                $this->retiredImages->add($upload->productId, $upload->replacedImageId);
            }

            $this->deleteRecordMadeBySync($upload);

            $updated = ProductImageModel::query()->whereKey($upload->imageId->value)->update([
                'shopwired_image_id' => $upload->image->id,
                'last_associated_at' => CarbonImmutable::now(),
                'awaits_sync' => true,
                ...ProductImageModelMapper::toModelAttributes($upload->image),
            ]);

            if ($updated === 0) {
                throw new RecordNotFoundException('Product image', $upload->imageId->value);
            }

            ProductImageUploadModel::query()
                ->where('product_image_id', $upload->imageId->value)
                ->first()
                ?->update(ProductImageUploadModelMapper::toUploadedAttributes($upload));
        });
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordLive(ProductImageUploadDTO $upload): void
    {
        $this->eloquentGateway->transact(static function () use ($upload): void {
            ProductImageModel::query()->whereKey($upload->imageId->value)->update([
                'live_master_version' => $upload->shopCopy->masterVersion,
                'live_settings_version' => $upload->shopCopy->settingsVersion,
                'upload_failure_reason' => null,
            ]);
            ProductImageUploadModel::query()->where('product_image_id', $upload->imageId->value)->delete();
        });
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function recordFailure(Uuid $imageId, string $reason): void
    {
        $this->eloquentGateway->transact(static function () use ($imageId, $reason): void {
            ProductImageModel::query()->whereKey($imageId->value)->update(['upload_failure_reason' => $reason]);
            // intentional: a refused add call left nothing in ShopWired for a later run to look for.
            ProductImageUploadModel::query()
                ->where('product_image_id', $imageId->value)
                ->whereNull('shopwired_image_id')
                ->delete();
        });
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function forget(Uuid $imageId): void
    {
        $this->eloquentGateway->query(static fn(): mixed => ProductImageUploadModel::query()
            ->where('product_image_id', $imageId->value)
            ->delete());
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function openAttemptsAfter(ProductImageUploadSubjectDTO $subject, ProductImageUploadAttemptDTO $attempt): array
    {
        return $this->eloquentGateway->query(static fn(): array => \array_values(
            ProductImageUploadModel::query()
                ->whereNull('shopwired_image_id')
                ->where('product_image_id', '!=', $subject->imageId->value)
                ->where('attempted_at', '>', $attempt->attemptedAt)
                ->whereHas('image', static fn(Builder $image): Builder => $image->where('product_external_id', $subject->productId->value))
                ->get()
                ->map(ProductImageUploadModelMapper::toAttempt(...))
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
    public function retiredShopwiredImageIds(IntId $productId): array
    {
        return $this->retiredImages->shopwiredImageIds($productId);
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deletedShopwiredImageIds(IntId $productId): array
    {
        $waiting = $this->eloquentGateway->query(static function () use ($productId): array {
            /** @var list<int> */
            return ProductImageModel::query()
                ->where('product_external_id', $productId->value)
                ->whereNotNull('shopwired_image_id')
                ->whereIn('id', ProductImageRemovalModel::query()->select('product_image_id')->whereNull('shopwired_image_ids'))
                ->pluck('shopwired_image_id')
                ->all();
        });

        return \array_values(\array_diff($this->retiredShopwiredImageIds($productId), $waiting));
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function shopwiredImageIdsOfOtherMasters(ProductImageUploadSubjectDTO $subject): array
    {
        return $this->eloquentGateway->query(static function () use ($subject): array {
            /** @var list<int> */
            return ProductImageModel::query()
                ->where('product_external_id', $subject->productId->value)
                ->whereKeyNot($subject->imageId->value)
                ->whereNotNull('shopwired_image_id')
                ->whereIn('id', ProductImageMasterModel::query()
                    ->select('product_image_id')
                    ->where('source', ProductImageMasterSource::Uploaded))
                ->pluck('shopwired_image_id')
                ->all();
        });
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function waitingShopCopy(ProductImageModel $image): ?ProductImageShopCopyVersionDTO
    {
        $shopCopy = ProductImageModelMapper::toShopCopyVersion($image);

        if ($image->removed_at !== null || $shopCopy === null || self::isLive($image, $shopCopy)) {
            return null;
        }

        // intentional: an imported master came from ShopWired, so its image is already live.
        $isUpload = $this->eloquentGateway->query(static fn(): bool => ProductImageMasterModel::query()
            ->where('product_image_id', $image->id)
            ->where('version', $shopCopy->masterVersion)
            ->where('source', ProductImageMasterSource::Uploaded)
            ->exists());

        return $isUpload ? $shopCopy : null;
    }

    /**
     * The latest alt text that came with a master and has not been in the shop.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function newAltText(ProductImageModel $image): ?string
    {
        return $this->eloquentGateway->query(static function () use ($image): ?string {
            /** @var string|null */
            return ProductImageMasterModel::query()
                ->where('product_image_id', $image->id)
                ->where('version', '>', $image->live_master_version ?? 0)
                ->where('version', '<=', $image->shop_copy_master_version ?? 0)
                ->whereNotNull('alt_text')
                ->orderByDesc('version')
                ->value('alt_text');
        });
    }

    private static function isLive(ProductImageModel $image, ProductImageShopCopyVersionDTO $shopCopy): bool
    {
        return $image->live_master_version === $shopCopy->masterVersion
            && $image->live_settings_version === $shopCopy->settingsVersion;
    }

    private function deleteRecordMadeBySync(ProductImageUploadDTO $upload): void
    {
        $duplicate = ProductImageModel::query()
            ->where('product_external_id', $upload->productId->value)
            ->where('shopwired_image_id', $upload->image->id)
            ->whereKeyNot($upload->imageId->value)
            ->first();

        if ($duplicate !== null) {
            ProductImageMasterModel::query()->where('product_image_id', $duplicate->id)->delete();
            $duplicate->delete();
        }
    }
}
