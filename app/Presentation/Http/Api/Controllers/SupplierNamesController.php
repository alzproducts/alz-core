<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Controllers;

use App\Application\Catalog\UseCases\ListDefaultSupplierNamesUseCase;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use Illuminate\Http\JsonResponse;

/**
 * @throws DatabaseExceptionInterface
 */
final readonly class SupplierNamesController
{
    public function __construct(
        private ListDefaultSupplierNamesUseCase $listDefaultSupplierNames,
    ) {}

    /**
     * @throws DatabaseExceptionInterface
     */
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['data' => $this->listDefaultSupplierNames->execute()]);
    }
}
