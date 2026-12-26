<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Repositories;

use App\Application\Catalog\Queries\ProductDetailQueryParams;
use App\Application\Contracts\Catalog\ProductImageRepositoryInterface;
use App\Application\Contracts\DatabaseGatewayInterface;
use App\Application\Contracts\Shopwired\ProductRepositoryInterface;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Catalog\Product\ValueObjects\Product;
use App\Domain\Catalog\Product\ValueObjects\ProductVariation;
use App\Domain\Catalog\Product\ValueObjects\ProductView;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Infrastructure\Catalog\Product\Mappers\ProductModelMapper;
use App\Infrastructure\Catalog\Product\Mappers\ProductVariationModelMapper;
use App\Infrastructure\Catalog\Product\Mappers\ProductViewAssembler;
use App\Infrastructure\Catalog\Product\Models\ProductModel;
use App\Infrastructure\Catalog\Product\Models\ProductVariationModel;
use App\Infrastructure\Catalog\Product\Models\ProductViewModel;
use App\Infrastructure\Catalog\Product\Repositories\InactiveProductRegister;
use App\Infrastructure\Database\DatabaseGateway;
use App\Infrastructure\Persistence\EloquentGateway;
use App\Infrastructure\Repositories\AbstractEloquentRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Override;

/**
 * @extends AbstractEloquentRepository<Product>
 */
final class EloquentProductRepository extends AbstractEloquentRepository implements ProductRepositoryInterface
{
    /** @var class-string<ProductModel> */
    private const string MODEL_CLASS = ProductModel::class;

    /** @var class-string<ProductViewModel> */
    private const string VIEW_MODEL_CLASS = ProductViewModel::class;

    /** @var list<string> */
    private const array EAGER_LOAD_RELATIONS = ['variations'];

    /** @var list<string> */
    private const array VIEW_DERIVATION_RELATIONS = [
        'stockItem.suppliers',
        'extraData',
        'variations.extraData',
        'variations.stockItem.suppliers',
    ];

    public function __construct(
        DatabaseGatewayInterface $gateway,
        EloquentGateway $eloquentGateway,
        private readonly ProductModelMapper $mapper,
        private readonly ProductViewAssembler $viewMapper,
        private readonly DatabaseGateway $dbGateway,
        private readonly ProductImageRepositoryInterface $productImages,
        private readonly InactiveProductRegister $inactiveProducts,
    ) {
        parent::__construct($gateway, $eloquentGateway);
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function findProductView(ProductDetailQueryParams $query): ProductView
    {
        $includes = \in_array(ProductInclude::Variations, $query->includes, true)
            ? $query->includes
            : [...$query->includes, ProductInclude::Variations];

        return $this->eloquentGateway->findOrFail(
            modelClass: self::VIEW_MODEL_CLASS,
            column: 'external_id',
            value: $query->productId->value,
            relations: self::VIEW_DERIVATION_RELATIONS,
            entityTypeName: 'Product',
            mapper: fn(ProductViewModel $model): ProductView => $this->viewMapper->toViewDomain($model, $includes),
        );
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function findDetailedProductView(IntId $productId, array $includes = []): ProductView
    {
        return $this->findProductView(new ProductDetailQueryParams($productId, $includes));
    }

    /**
     * {@inheritDoc}
     *
     * @param Product $entity
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function save(object $entity): void
    {
        /** @var Product $entity */
        $this->performSave($entity);
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function saveFromWebhook(Product $product, array $presentEmbeds = []): void
    {
        $this->performWebhookSave($product, $presentEmbeds);
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function performSave(Product $product, array $extra = []): void
    {
        $this->performUpsert(
            product: $product,
            attributes: [...ProductModelMapper::toModelAttributes($product), ...$extra],
            shouldSyncVariations: $product->variations !== null,
            source: 'api',
        );
    }

    /**
     * @param list<string> $presentEmbeds
     * @param array<string, mixed> $extra
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function performWebhookSave(Product $product, array $presentEmbeds, array $extra = []): void
    {
        $this->performUpsert(
            product: $product,
            attributes: [...ProductModelMapper::toWebhookAttributes($product, $presentEmbeds), ...$extra],
            shouldSyncVariations: \in_array('variations', $presentEmbeds, true) && $product->variations !== null,
            source: 'webhook',
        );
    }

    /**
     * @param array<string, mixed> $attributes
     * @param 'api'|'webhook' $source
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function performUpsert(Product $product, array $attributes, bool $shouldSyncVariations, string $source): void
    {
        try {
            $replaced = $this->eloquentGateway->transact(function () use ($product, $attributes, $shouldSyncVariations): ?ProductModel {
                $replaced = ProductUpsertDiagnostic::lockStored($this->dbGateway->connection(), $product->id);
                $this->eloquentGateway->upsertOne(
                    modelClass: self::MODEL_CLASS,
                    attributes: $attributes,
                    uniqueBy: ['external_id'],
                );

                if ($shouldSyncVariations) {
                    $this->syncVariations($product);
                }

                if (\array_key_exists('images', $attributes)) {
                    $this->productImages->recordAssociated(IntId::from($product->id), $product->images);
                }

                $this->inactiveProducts->recordSynced($product->id, $product->isActive);

                return $replaced;
            }, attempts: 3);
        } catch (DatabaseOperationFailedException $e) {
            $this->logCrossTableSkuConflictIfApplicable($e, $product);

            throw $e;
        }

        ProductUpsertDiagnostic::log($product, $source, $replaced, $shouldSyncVariations);
    }

    /**
     * {@inheritDoc}
     *
     * @return list<int>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function getAllExternalIds(): array
    {
        return $this->eloquentGateway->query(static function (): array {
            /** @var list<int> */
            return self::MODEL_CLASS::query()
                ->pluck('external_id')
                ->all();
        });
    }

    /**
     * {@inheritDoc}
     *
     * @return list<int>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function getAllVariationExternalIds(): array
    {
        return $this->eloquentGateway->query(static function (): array {
            /** @var list<int> */
            return ProductVariationModel::query()
                ->pluck('external_id')
                ->all();
        });
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteByExternalIds(array $externalIds): int
    {
        return $this->eloquentGateway->transact(function () use ($externalIds): int {
            $deleted = $this->eloquentGateway->deleteWhereIn(self::MODEL_CLASS, 'external_id', $externalIds);
            $this->inactiveProducts->recordDeleted($externalIds);

            return $deleted;
        });
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function getBasicProduct(Sku|IntId $identifier): Product|ProductVariation
    {
        return $identifier instanceof IntId
            ? $this->getBasicProductById($identifier)
            : $this->getBasicProductBySku($identifier);
    }

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    private function getBasicProductById(IntId $id): Product|ProductVariation
    {
        try {
            return $this->eloquentGateway->findOrFail(
                modelClass: self::MODEL_CLASS,
                column: 'external_id',
                value: $id->value,
                relations: self::EAGER_LOAD_RELATIONS,
                entityTypeName: 'Product',
                mapper: fn(ProductModel $model): Product => $this->mapModelToDomain($model),
            );
        } catch (RecordNotFoundException) {
            Log::debug('Product not found by ID, trying variation', ['external_id' => $id->value]);
        }

        return $this->eloquentGateway->findOrFail(
            modelClass: ProductVariationModel::class,
            column: 'external_id',
            value: $id->value,
            relations: [],
            entityTypeName: 'Product or Variation',
            mapper: static fn(ProductVariationModel $model): ProductVariation => ProductVariationModelMapper::toDomain($model),
        );
    }

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    private function getBasicProductBySku(Sku $sku): Product|ProductVariation
    {
        try {
            return $this->eloquentGateway->findOrFail(
                modelClass: self::MODEL_CLASS,
                column: 'sku',
                value: $sku->value,
                relations: self::EAGER_LOAD_RELATIONS,
                entityTypeName: 'Product',
                mapper: fn(ProductModel $model): Product => $this->mapModelToDomain($model),
            );
        } catch (RecordNotFoundException) {
            Log::debug('Product not found by SKU, trying variation', ['sku' => $sku->value]);
        }

        return $this->eloquentGateway->findOrFail(
            modelClass: ProductVariationModel::class,
            column: 'sku',
            value: $sku->value,
            relations: [],
            entityTypeName: 'Product or Variation',
            mapper: static fn(ProductVariationModel $model): ProductVariation => ProductVariationModelMapper::toDomain($model),
        );
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function getProduct(Sku|IntId $identifier): Product
    {
        return $this->eloquentGateway->findOrFail(
            modelClass: self::MODEL_CLASS,
            column: self::columnForIdentifier($identifier),
            value: $identifier->value,
            relations: self::EAGER_LOAD_RELATIONS,
            entityTypeName: 'Product',
            mapper: fn(ProductModel $model): Product => $this->mapModelToDomain($model),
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
    public function getVariation(Sku|IntId $identifier): ProductVariation
    {
        return $this->eloquentGateway->findOrFail(
            modelClass: ProductVariationModel::class,
            column: self::columnForIdentifier($identifier),
            value: $identifier->value,
            relations: [],
            entityTypeName: 'Variation',
            mapper: static fn(ProductVariationModel $model): ProductVariation => ProductVariationModelMapper::toDomain($model),
        );
    }

    private static function columnForIdentifier(Sku|IntId $identifier): string
    {
        return $identifier instanceof IntId ? 'external_id' : 'sku';
    }

    /**
     * {@inheritDoc}
     *
     * @return list<string>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function getAllSkus(): array
    {
        return $this->eloquentGateway->query(static function (): array {
            /** @var list<string> */
            return self::MODEL_CLASS::query()
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->select('sku')
                ->union(
                    ProductVariationModel::query()
                        ->whereNotNull('sku')
                        ->where('sku', '!=', '')
                        ->select('sku'),
                )
                ->pluck('sku')
                ->all();
        });
    }

    /**
     * {@inheritDoc}
     *
     * @return array<int, list<string>>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function getSkusGroupedByProductId(): array
    {
        return $this->dbGateway->query(function (): array {
            $sql = <<<'SQL'
                SELECT product_id, json_agg(sku) as skus
                FROM (
                    SELECT external_id as product_id, sku
                    FROM shopwired.products
                    WHERE sku IS NOT NULL AND sku != ''
                    UNION ALL
                    SELECT product_external_id as product_id, sku
                    FROM shopwired.product_variations
                    WHERE sku IS NOT NULL AND sku != ''
                ) combined
                GROUP BY product_id
                SQL;

            /** @var list<object{product_id: int, skus: string}> $rows */
            $rows = $this->dbGateway->connection()->select($sql);

            /** @var array<int, list<string>> $result */
            $result = [];

            foreach ($rows as $row) {
                /** @var list<string> $skus */
                $skus = \json_decode($row->skus, true);
                $result[$row->product_id] = $skus;
            }

            return $result;
        });
    }

    protected function getModelClass(): string
    {
        return self::MODEL_CLASS;
    }

    #[Override]
    protected function getEagerLoadRelations(): array
    {
        return self::EAGER_LOAD_RELATIONS;
    }

    protected function getEntityIdentifier(object $entity): int
    {
        /** @var Product $entity */
        return $entity->id;
    }

    /**
     * {@inheritDoc}
     *
     * @param Product $entity
     */
    protected function entityToAttributes(object $entity): array
    {
        /** @var Product $entity */
        return ProductModelMapper::toModelAttributes($entity);
    }

    /**
     * {@inheritDoc}
     */
    protected function getUpsertKeys(): array
    {
        return ['external_id'];
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    #[Override]
    protected function mapModelToDomain(Model $model): Product
    {
        /** @var ProductModel $model */
        return $this->mapper->toDomain($model, $model->variations);
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function updateStock(Sku $sku, bool $isVariation, int $newQuantity): void
    {
        $modelClass = $isVariation ? ProductVariationModel::class : self::MODEL_CLASS;

        $affected = $this->eloquentGateway->updateWhere(
            modelClass: $modelClass,
            column: 'sku',
            value: $sku->value,
            data: ['stock' => $newQuantity],
        );

        if ($affected === 0) {
            $entityType = $isVariation ? 'ProductVariation' : $this->getEntityTypeName();
            throw new RecordNotFoundException($entityType, $sku->value);
        }
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function getProductByAnySku(Sku $sku): Product
    {
        try {
            return $this->getProduct($sku);
        } catch (RecordNotFoundException) {
            Log::debug('Product not found by master SKU, trying variations', ['sku' => $sku->value]);
        }

        /** @var int|null $productExternalId */
        $productExternalId = $this->eloquentGateway->query(
            static function () use ($sku): ?int {
                /** @var int|null */
                return ProductVariationModel::query()
                    ->where('sku', $sku->value)
                    ->value('product_external_id');
            },
        );

        if ($productExternalId === null) {
            throw new RecordNotFoundException('Product', $sku->value);
        }

        return $this->getProduct(IntId::from($productExternalId));
    }

    /**
     * {@inheritDoc}
     *
     * @return list<ProductView>
     *
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function findProductViewsOnSale(): array
    {
        $includes = [ProductInclude::Variations, ProductInclude::CustomFields];

        return $this->eloquentGateway->query(function () use ($includes): array {
            $query = self::VIEW_MODEL_CLASS::query()
                ->with(self::VIEW_DERIVATION_RELATIONS)
                ->where('has_any_sale', true);

            /** @var list<ProductView> */
            return $query->get()
                ->map(fn(ProductViewModel $model): ProductView => $this->viewMapper->toViewDomain($model, $includes))
                ->all();
        });
    }

    /**
     * {@inheritDoc}
     *
     * @return list<int>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function findExternalIdsInCategory(int $categoryId): array
    {
        return $this->eloquentGateway->query(static function () use ($categoryId): array {
            /** @var list<int> */
            return self::MODEL_CLASS::query()
                ->whereJsonContains('category_ids', $categoryId)
                ->pluck('external_id')
                ->all();
        });
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function hasSaleStateDrift(IntId $productId, int $saleCategoryId): bool
    {
        return $this->eloquentGateway->query(static fn(): bool => self::buildSalePriceCategoryMismatchQuery($saleCategoryId)
                ->where('external_id', $productId->value)
                ->exists());
    }

    /**
     * {@inheritDoc}
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function getAllProductsWithSaleStateDrift(int $saleCategoryId): array
    {
        return $this->eloquentGateway->query(static function () use ($saleCategoryId): array {
            /** @var list<int> */
            return self::buildSalePriceCategoryMismatchQuery($saleCategoryId)
                ->pluck('external_id')
                ->all();
        });
    }

    // intentional: custom fields are left out; local JSONB lags ShopWired writes,
    // so including them re-triggers reconciliation forever.
    /** @return Builder<ProductViewModel> */
    private static function buildSalePriceCategoryMismatchQuery(int $saleCategoryId): Builder
    {
        $saleCategoryJson = '[' . $saleCategoryId . ']';

        return self::VIEW_MODEL_CLASS::query()
            ->select('external_id')
            ->where(static function (Builder $q) use ($saleCategoryJson): void {
                $q->where(static function (Builder $onSale) use ($saleCategoryJson): void {
                    $onSale->where('has_any_sale', true)
                        ->whereRaw('NOT (category_ids @> ?::jsonb)', [$saleCategoryJson]);
                })->orWhere(static function (Builder $notOnSale) use ($saleCategoryJson): void {
                    $notOnSale->where('has_any_sale', false)
                        ->whereRaw('category_ids @> ?::jsonb', [$saleCategoryJson]);
                });
            });
    }

    /**
     * {@inheritDoc}
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteByExternalId(IntId $externalId): void
    {
        if ($this->deleteByExternalIds([$externalId->value]) === 0) {
            throw new RecordNotFoundException($this->getEntityTypeName(), $externalId->value);
        }
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function syncVariations(Product $product): void
    {
        $this->eloquentGateway->deleteWhere(
            modelClass: ProductVariationModel::class,
            column: 'product_external_id',
            value: $product->id,
        );

        if ($product->variations !== null && $product->variations !== []) {
            /** @var string $productUuid */
            $productUuid = self::MODEL_CLASS::query()
                ->where('external_id', $product->id)
                ->value('id');

            /** @var list<array<string, mixed>> $rows */
            $rows = \array_map(
                static fn(ProductVariation $v): array => [
                    'product_id' => $productUuid,
                    ...ProductVariationModelMapper::toModelAttributes($v),
                ],
                $product->variations,
            );

            $this->eloquentGateway->insertMany(
                modelClass: ProductVariationModel::class,
                rows: $rows,
            );
        }
    }

    private function logCrossTableSkuConflictIfApplicable(
        DatabaseOperationFailedException $e,
        Product $product,
    ): void {
        $conflict = self::extractCrossTableSkuConflict($e->reason);

        if ($conflict === null) {
            return;
        }

        Log::error('Cross-table SKU conflict - fix in ShopWired admin', [
            'product_external_id' => $product->id,
            'product_title' => $product->title,
            'conflicting_sku' => $conflict['sku'],
            'conflict_table' => $conflict['table'],
            'action_required' => 'SKU exists in both products and variations tables - ensure unique SKUs',
        ]);
    }

    /**
     * @return array{sku: string, table: string}|null
     */
    private static function extractCrossTableSkuConflict(string $message): ?array
    {
        if (\preg_match(
            "/Cross-table SKU conflict: '([^']+)' already exists in (shopwired\\.\\w+)/",
            $message,
            $matches,
        ) === 1) {
            return [
                'sku' => $matches[1],
                'table' => $matches[2],
            ];
        }

        return null;
    }
}
