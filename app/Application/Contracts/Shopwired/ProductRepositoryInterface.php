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
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\ValueObjects\IntId;

/**
 * @extends RepositoryWriteInterface<Product>
 */
interface ProductRepositoryInterface extends RepositoryWriteInterface
{
    /**
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseExceptionInterface
     * @throws MissingRequiredDataException
     */
    public function findProductView(ProductDetailQueryParams $query): ProductView;

    /**
     * @param list<ProductInclude> $includes
     *
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseExceptionInterface
     * @throws MissingRequiredDataException
     */
    public function findDetailedProductView(IntId $productId, array $includes = []): ProductView;

    /**
     * @return list<int>
     *
     * @throws DatabaseExceptionInterface
     */
    public function getAllExternalIds(): array;

    /**
     * @return list<int>
     *
     * @throws DatabaseExceptionInterface
     */
    public function getAllVariationExternalIds(): array;

    /**
     * @param list<int> $externalIds
     *
     * @throws DatabaseExceptionInterface
     */
    public function deleteByExternalIds(array $externalIds): int;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseExceptionInterface
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     */
    public function getBasicProduct(Sku|IntId $identifier): Product|ProductVariation;

    /**
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseExceptionInterface
     * @throws MissingRequiredDataException
     */
    public function getProduct(Sku|IntId $identifier): Product;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseExceptionInterface
     */
    public function getVariation(Sku|IntId $identifier): ProductVariation;

    /**
     * @return list<string>
     *
     * @throws DatabaseExceptionInterface
     */
    public function getAllSkus(): array;

    /**
     * @return array<int, list<string>>
     *
     * @throws DatabaseExceptionInterface
     */
    public function getSkusGroupedByProductId(): array;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseExceptionInterface
     */
    public function updateStock(Sku $sku, bool $isVariation, int $newQuantity): void;

    /**
     * @param list<string> $presentEmbeds
     *
     * @throws DatabaseExceptionInterface
     */
    public function saveFromWebhook(Product $product, array $presentEmbeds = []): void;

    /**
     * @throws RecordNotFoundException
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseExceptionInterface
     * @throws MissingRequiredDataException
     */
    public function getProductByAnySku(Sku $sku): Product;

    /**
     * @throws RecordNotFoundException
     * @throws DatabaseExceptionInterface
     */
    public function deleteByExternalId(IntId $externalId): void;

    /**
     * @return list<ProductView>
     *
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseExceptionInterface
     * @throws MissingRequiredDataException
     */
    public function findProductViewsOnSale(): array;

    /**
     * @return list<int>
     *
     * @throws DatabaseExceptionInterface
     */
    public function findExternalIdsInCategory(int $categoryId): array;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function hasSaleStateDrift(IntId $productId, int $saleCategoryId): bool;

    /**
     * @return list<int>
     *
     * @throws DatabaseExceptionInterface
     */
    public function getAllProductsWithSaleStateDrift(int $saleCategoryId): array;
}
