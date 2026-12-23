<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface BestSellersRankingStateQueryRepositoryInterface
{
    /**
     * @return list<int>
     *
     * @throws DatabaseExceptionInterface
     */
    public function findTopRankedProductIds(int $limit): array;
}
