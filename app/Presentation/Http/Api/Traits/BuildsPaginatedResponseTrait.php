<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Traits;

use App\Domain\ValueObjects\PaginatedList;
use App\Presentation\Http\Api\Responses\QueryStringPaginatorFactory;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;

trait BuildsPaginatedResponseTrait
{
    /**
     * @param PaginatedList<mixed> $result
     * @param class-string<JsonResource> $resourceClass
     */
    protected function paginatedResponse(PaginatedList $result, string $resourceClass): ResourceCollection
    {
        return $resourceClass::collection(QueryStringPaginatorFactory::make(
            $result->items,
            $result->total,
            $result->perPage,
            $result->currentPage,
        ));
    }
}
