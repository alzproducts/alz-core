<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Application\Catalog\Queries\ProductDetailQueryParams;
use App\Application\Contracts\RepositoryWriteInterface;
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

/**
 * @extends RepositoryWriteInterface<Product>
 */
interface ProductRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws MissingRequiredDataException
     */
    public function findProductView(ProductDetailQueryParams $query): ProductView;

    /**
     * @param list<ProductInclude> $includes
     *
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws MissingRequiredDataException
     */
    public function findDetailedProductView(IntId $productId, array $includes = []): ProductView;

    /**
     * @return list<int>
     *
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     */
    public function getAllExternalIds(): array;

    /**
     * @return list<int>
     *
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     */
    public function getAllVariationExternalIds(): array;

    /**
     * @param list<int> $externalIds
     *
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     */
    public function deleteByExternalIds(array $externalIds): int;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     * @throws DuplicateRecordException
     */
    public function getBasicProduct(Sku|IntId $identifier): Product|ProductVariation;

    /**
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws MissingRequiredDataException
     * @throws DuplicateRecordException
     */
    public function getProduct(Sku|IntId $identifier): Product;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     */
    public function getVariation(Sku|IntId $identifier): ProductVariation;

    /**
     * @return list<string>
     *
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     */
    public function getAllSkus(): array;

    /**
     * @return array<int, list<string>>
     *
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     */
    public function getSkusGroupedByProductId(): array;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     */
    public function updateStock(Sku $sku, bool $isVariation, int $newQuantity): void;

    /**
     * @param list<string> $presentEmbeds
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function saveFromWebhook(Product $product, array $presentEmbeds = []): void;

    /**
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws MissingRequiredDataException
     * @throws DuplicateRecordException
     */
    public function getProductByAnySku(Sku $sku): Product;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteByExternalId(IntId $externalId): void;

    /**
     * @return list<ProductView>
     *
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws MissingRequiredDataException
     */
    public function findProductViewsOnSale(): array;

    /**
     * @return list<int>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function findExternalIdsInCategory(int $categoryId): array;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function hasSaleStateDrift(IntId $productId, int $saleCategoryId): bool;

    /**
     * @return list<int>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function getAllProductsWithSaleStateDrift(int $saleCategoryId): array;
}
