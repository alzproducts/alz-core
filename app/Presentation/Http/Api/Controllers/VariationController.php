<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Controllers;

use App\Application\Catalog\UseCases\ListVariationsUseCase;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\InvalidEnumValueException;
use App\Presentation\Http\Api\DTOs\ListVariationsRequestDTO;
use App\Presentation\Http\Api\Resources\VariationListResource;
use App\Presentation\Http\Api\Traits\BuildsPaginatedResponseTrait;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * @throws DatabaseExceptionInterface
 */
final readonly class VariationController
{
    use BuildsPaginatedResponseTrait;

    public function __construct(
        private ListVariationsUseCase $listVariationsUseCase,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     * @throws InvalidEnumValueException
     */
    public function index(ListVariationsRequestDTO $data): ResourceCollection
    {
        $result = $this->listVariationsUseCase->execute($data->toQuery());

        return $this->paginatedResponse($result, VariationListResource::class);
    }
}
