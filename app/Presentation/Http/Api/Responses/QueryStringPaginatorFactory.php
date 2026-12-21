<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Responses;

use Illuminate\Pagination\LengthAwarePaginator;

final class QueryStringPaginatorFactory
{
    /**
     * @template TValue
     *
     * @param array<int, TValue> $items
     *
     * @return LengthAwarePaginator<int, TValue>
     */
    public static function make(array $items, int $total, int $perPage, int $currentPage): LengthAwarePaginator
    {
        return (new LengthAwarePaginator(
            items: $items,
            total: $total,
            perPage: $perPage,
            currentPage: $currentPage,
            options: ['path' => LengthAwarePaginator::resolveCurrentPath()],
        ))->withQueryString();
    }
}
