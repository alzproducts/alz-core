<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Controllers;

use App\Application\Catalog\Queries\ProductDetailQueryParams;
use App\Application\Catalog\UseCases\GetProductCustomFieldsUseCase;
use App\Application\Catalog\UseCases\GetProductUseCase;
use App\Application\Catalog\UseCases\ListProductsUseCase;
use App\Application\Catalog\UseCases\StoreProductListFragmentsUseCase;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\IntId;
use App\Presentation\Http\Api\DTOs\GetProductCustomFieldsRequestDTO;
use App\Presentation\Http\Api\DTOs\ListProductsRequestDTO;
use App\Presentation\Http\Api\DTOs\ShowProductRequestDTO;
use App\Presentation\Http\Api\Resources\CustomFieldValueResource;
use App\Presentation\Http\Api\Resources\ProductDetailResource;
use App\Presentation\Http\Api\Responses\ProductListResponseFactory;
use App\Presentation\Http\Api\Support\VisibleCustomFieldsMapper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * @throws InvalidCustomFieldValueException
 * @throws DatabaseOperationFailedException
 * @throws DuplicateRecordException
 * @throws ExternalServiceUnavailableException
 * @throws MissingRequiredDataException
 * @throws ResourceNotFoundException
 */
final readonly class ProductController
{
    public function __construct(
        private ListProductsUseCase $listProductsUseCase,
        private GetProductUseCase $getProductUseCase,
        private GetProductCustomFieldsUseCase $getProductCustomFieldsUseCase,
        private VisibleCustomFieldsMapper $visibleCustomFieldsMapper,
        private StoreProductListFragmentsUseCase $storeProductListFragmentsUseCase,
    ) {}

    /**
     * @throws InvalidCustomFieldValueException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidEnumValueException
     * @throws MissingRequiredDataException
     */
    public function index(ListProductsRequestDTO $data, Request $request): JsonResponse
    {
        $page = $this->listProductsUseCase->execute($data->toQuery());
        $built = ProductListResponseFactory::make($page, $request);
        $this->storeProductListFragmentsUseCase->execute($built->renderedFragments);

        return $built->response;
    }

    /**
     * @throws ResourceNotFoundException When product not found
     * @throws InvalidCustomFieldValueException When custom field value type mismatches definition
     * @throws DatabaseOperationFailedException On query failure
     * @throws DuplicateRecordException On constraint violation
     * @throws ExternalServiceUnavailableException When database temporarily unavailable
     * @throws RecordNotFoundException When product row not found in database
     * @throws InvalidEnumValueException
     * @throws MissingRequiredDataException
     */
    public function show(int $productId, ShowProductRequestDTO $data, Request $request): ProductDetailResource
    {
        $result = $this->getProductUseCase->execute(
            new ProductDetailQueryParams(
                productId: IntId::from($productId),
                includes: \array_map(ProductInclude::fromValue(...), $data->validatedIncludes()),
            ),
        );

        return new ProductDetailResource(
            $result,
            $this->visibleCustomFieldsMapper->filter(
                $request,
                CustomFieldItemType::Product,
                $result->product->customFields,
            ),
        );
    }

    /**
     * @throws ResourceNotFoundException When product not found
     * @throws InvalidCustomFieldValueException When custom field value type mismatches definition
     * @throws DatabaseOperationFailedException On query failure
     * @throws DuplicateRecordException On constraint violation
     * @throws ExternalServiceUnavailableException When database temporarily unavailable
     * @throws RecordNotFoundException When product row not found in database
     * @throws MissingRequiredDataException
     */
    public function customFields(int $productId, GetProductCustomFieldsRequestDTO $data, Request $request): ResourceCollection
    {
        $fields = $this->getProductCustomFieldsUseCase->execute(
            productId: $productId,
            fieldNames: $data->fieldNames(),
        );

        return CustomFieldValueResource::collection(
            $this->visibleCustomFieldsMapper->filter($request, CustomFieldItemType::Product, $fields)->toList(),
        );
    }
}
