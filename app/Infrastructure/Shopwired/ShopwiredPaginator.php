<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired;

use App\Infrastructure\Shopwired\Contracts\PaginatableQueryParamsInterface;
use Closure;
use Generator;

/**
 * @internal
 */
final readonly class ShopwiredPaginator
{
    /**
     * @template T
     * @template P of PaginatableQueryParamsInterface
     *
     * @param P $params
     * @param Closure(P): list<T> $fetchPage
     * @param-immediately-invoked-callable $fetchPage
     *
     * @return list<T>
     */
    public static function fetchAll(
        PaginatableQueryParamsInterface $params,
        Closure $fetchPage,
        ?int $knownTotal = null,
    ): array {
        $allItems = [];
        $currentParams = $params;

        do {
            /** @var list<T> $pageItems */
            $pageItems = $fetchPage($currentParams);
            $allItems = [...$allItems, ...$pageItems];

            if (\count($pageItems) < $currentParams->getCount()) {
                break;
            }

            if (($knownTotal !== null) && (\count($allItems) >= $knownTotal)) {
                break;
            }

            $currentParams = $currentParams->nextPage();
        } while (true);

        return $allItems;
    }

    /**
     * @template T
     * @template P of PaginatableQueryParamsInterface
     *
     * @param P $params
     * @param Closure(P): list<T> $fetchPage
     * @param-immediately-invoked-callable $fetchPage
     *
     * @return Generator<int, list<T>, mixed, void>
     */
    public static function pages(
        PaginatableQueryParamsInterface $params,
        Closure $fetchPage,
        ?int $knownTotal = null,
    ): Generator {
        $currentParams = $params;
        $totalFetched = 0;
        $pageNumber = 0;

        do {
            /** @var list<T> $pageItems */
            $pageItems = $fetchPage($currentParams);
            $totalFetched += \count($pageItems);

            yield $pageNumber => $pageItems;

            if (\count($pageItems) < $currentParams->getCount()) {
                break;
            }

            if (($knownTotal !== null) && ($totalFetched >= $knownTotal)) {
                break;
            }

            $currentParams = $currentParams->nextPage();
            $pageNumber++;
        } while (true);
    }

    public static function calculatePageCount(int $totalItems, int $pageSize): int
    {
        if (($totalItems <= 0) || ($pageSize <= 0)) {
            return 0;
        }

        return (int) \ceil($totalItems / $pageSize);
    }
}
