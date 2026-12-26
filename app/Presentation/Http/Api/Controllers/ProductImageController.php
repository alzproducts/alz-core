<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Controllers;

use App\Application\Catalog\UseCases\ListProductImagesUseCase;
use App\Application\Catalog\UseCases\RemoveProductImageUseCase;
use App\Application\Catalog\UseCases\UploadProductImageUseCase;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\Exceptions\ProductImageInUseException;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Data\MissingRequiredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Presentation\Http\Api\DTOs\UploadProductImageRequestDTO;
use App\Presentation\Http\Api\Resources\ProductImageResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Symfony\Component\HttpFoundation\Response;

final readonly class ProductImageController
{
    public function __construct(
        private ListProductImagesUseCase $listImages,
        private UploadProductImageUseCase $uploadImage,
        private RemoveProductImageUseCase $removeImage,
    ) {}

    /**
     * @throws RecordNotFoundException When there is no such product (404)
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function index(int $productId): ResourceCollection
    {
        return ProductImageResource::collection($this->listImages->execute(IntId::from($productId)));
    }

    /**
     * @throws RecordNotFoundException When there is no such product (404)
     * @throws ValidationFailedException When the file is over 20 MB, not a JPEG or PNG, or damaged (422)
     * @throws StorageOperationFailedException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function store(int $productId, UploadProductImageRequestDTO $data): JsonResponse
    {
        return $this->upload($productId, null, $data);
    }

    /**
     * @throws RecordNotFoundException When the image is not on the product (404)
     * @throws ValidationFailedException When the file is over 20 MB, not a JPEG or PNG, or damaged (422)
     * @throws StorageOperationFailedException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function update(int $productId, string $imageId, UploadProductImageRequestDTO $data): JsonResponse
    {
        return $this->upload($productId, new Uuid($imageId), $data);
    }

    /**
     * @throws ProductImageInUseException When a variation uses the image (409)
     * @throws RecordNotFoundException When the image is not on the product (404)
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ResourceNotAvailableException
     * @throws InvalidApiResponseException
     * @throws InvalidCustomFieldValueException
     * @throws MissingRequiredDataException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function destroy(int $productId, string $imageId): JsonResponse
    {
        $this->removeImage->execute(new Uuid($imageId), IntId::from($productId));

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * @throws RecordNotFoundException When there is no such product, or the image is not on it (404)
     * @throws ValidationFailedException When the file is over 20 MB, not a JPEG or PNG, or damaged (422)
     * @throws StorageOperationFailedException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function upload(int $productId, ?Uuid $replacesImageId, UploadProductImageRequestDTO $data): JsonResponse
    {
        $image = $this->uploadImage->execute($data->toCommand(IntId::from($productId), $replacesImageId));

        return ProductImageResource::make($image)->response()->setStatusCode(Response::HTTP_ACCEPTED);
    }
}
