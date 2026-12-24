<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Controllers;

use App\Application\Catalog\UseCases\ListProductProfitExceptionsUseCase;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\ValidationFailedException;
use App\Presentation\Http\Api\DTOs\ProductProfitExceptionsRequestDTO;
use App\Presentation\Http\Api\Resources\ProductProfitExceptionResource;
use App\Presentation\Http\Api\Traits\BuildsPaginatedResponseTrait;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * @throws DatabaseExceptionInterface
 * @throws ValidationFailedException
 */
final readonly class ProductProfitExceptionsController
{
    use BuildsPaginatedResponseTrait;

    public function __construct(
        private ListProductProfitExceptionsUseCase $listExceptions,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     * @throws ValidationFailedException
     */
    public function __invoke(ProductProfitExceptionsRequestDTO $data): ResourceCollection
    {
        return $this->paginatedResponse($this->listExceptions->execute($data->toQuery()), ProductProfitExceptionResource::class);
    }
}
