<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Controllers;

use App\Application\Catalog\UseCases\RefreshBrandViewUseCase;
use App\Application\Catalog\UseCases\UpdateBrandCustomFieldsUseCase;
use App\Application\Catalog\UseCases\UpdateBrandFieldsUseCase;
use App\Application\Shopwired\UseCases\SyncBrandsUseCase;
use App\Domain\Access\ValueObjects\AuthenticatedUser;
use App\Domain\Catalog\CustomFields\Enums\FieldAccess;
use App\Domain\Catalog\CustomFields\Exceptions\AdminOnlyCustomFieldWriteException;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\IntId;
use App\Presentation\Http\Api\DTOs\UpdateBrandFieldsRequestDTO;
use App\Presentation\Http\Api\DTOs\UpdateCustomFieldsRequestDTO;
use Illuminate\Http\JsonResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final readonly class BrandUpdateController
{
    public function __construct(
        private UpdateBrandFieldsUseCase $fieldsUseCase,
        private UpdateBrandCustomFieldsUseCase $customFieldsUseCase,
        private RefreshBrandViewUseCase $refreshUseCase,
        private SyncBrandsUseCase $syncAllUseCase,
    ) {}

    /**
     * @throws ResourceNotAvailableException When brand not found (404)
     * @throws InvalidApiRequestException When request parameters invalid (400)
     * @throws AuthenticationExpiredException When credentials invalid (401/403)
     * @throws ExternalServiceUnavailableException When API unavailable
     */
    public function updateFields(int $brandId, UpdateBrandFieldsRequestDTO $data): JsonResponse
    {
        $this->fieldsUseCase->execute(
            brandId: IntId::from($brandId),
            fields: $data->fields,
        );

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * @throws AdminOnlyCustomFieldWriteException When a field is hidden from the caller's role (403)
     * @throws ValidationFailedException When fields fail validation
     * @throws ResourceNotAvailableException When brand not found (404)
     * @throws InvalidApiRequestException When request parameters are invalid (400)
     * @throws AuthenticationExpiredException When credentials invalid/expired (401/403)
     * @throws ExternalServiceUnavailableException When API unavailable or connection fails
     * @throws InvalidApiResponseException When response parsing fails
     * @throws DatabaseOperationFailedException When custom field registry fails to load
     * @throws DuplicateRecordException On constraint violation
     */
    public function updateCustomFields(int $brandId, UpdateCustomFieldsRequestDTO $data, AuthenticatedUser $user): JsonResponse
    {
        $this->customFieldsUseCase->execute(
            brandId: IntId::from($brandId),
            rawFields: $data->custom_fields,
            access: FieldAccess::forRoleName($user->roleName),
        );

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * @throws ResourceNotAvailableException When brand not found in ShopWired (404)
     * @throws AuthenticationExpiredException When credentials invalid (401/403)
     * @throws InvalidApiRequestException When request parameters invalid (400)
     * @throws InvalidApiResponseException When API response parsing fails
     * @throws ExternalServiceUnavailableException When API unavailable
     * @throws DatabaseOperationFailedException When database save fails
     * @throws DuplicateRecordException When unique constraint violated
     */
    public function refresh(int $brandId): JsonResponse
    {
        $this->refreshUseCase->execute(IntId::from($brandId));

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * @throws AuthenticationExpiredException When ShopWired credentials invalid/expired
     * @throws InvalidApiRequestException When request parameters invalid
     * @throws ExternalServiceUnavailableException When ShopWired API unavailable
     * @throws InvalidApiResponseException When API response parsing fails
     * @throws RuntimeException When API returns zero brands (unexpected)
     */
    public function refreshAll(): JsonResponse
    {
        $this->syncAllUseCase->execute();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}
