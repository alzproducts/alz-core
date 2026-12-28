<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Repositories;

use App\Application\Contracts\Shopwired\SaleSettingsRepositoryInterface;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Persistence\EloquentGateway;
use App\Infrastructure\Shopwired\Models\ProductSaleSettingsModel;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Override;

final readonly class EloquentSaleSettingsRepository implements SaleSettingsRepositoryInterface
{
    /** @var class-string<ProductSaleSettingsModel> */
    private const string MODEL_CLASS = ProductSaleSettingsModel::class;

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
    #[Override]
    public function save(IntId $productId, SaleSettings $settings): void
    {
        $this->eloquentGateway->upsertOne(
            modelClass: self::MODEL_CLASS,
            attributes: [
                'product_external_id' => $productId->value,
                'sale_reason' => $settings->saleReason,
                'sale_comments' => $settings->saleComments,
                'sale_start_date' => $settings->saleStartDate?->format('Y-m-d'),
                'sale_end_date' => $settings->saleEndDate?->format('Y-m-d'),
                'sale_ends_stock' => $settings->saleEndsStock,
            ],
            uniqueBy: ['product_external_id'],
        );
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function findByProduct(IntId $productId): ?SaleSettings
    {
        return $this->eloquentGateway->query(static function () use ($productId): ?SaleSettings {
            $model = ProductSaleSettingsModel::query()
                ->where('product_external_id', $productId->value)
                ->first();

            return $model?->toDomain();
        });
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function deleteUnlessSavedAfter(IntId $productId, DateTimeImmutable $time): void
    {
        $this->deleteSavedUpTo($productId, CarbonImmutable::instance($time));
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function deleteUnlessSaleStarting(IntId $productId): void
    {
        $this->deleteSavedUpTo($productId, ProductSaleSettingsModel::startingSaleCutoff());
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function deleteSavedUpTo(IntId $productId, CarbonImmutable $lastSave): void
    {
        $this->eloquentGateway->deleteWhereAllBetween(
            modelClass: self::MODEL_CLASS,
            criteria: ['product_external_id' => $productId->value],
            column: 'updated_at',
            from: '-infinity',
            to: $lastSave->toIso8601String(),
        );
    }
}
