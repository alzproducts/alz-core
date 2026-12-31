<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface CreditProductPopularityRankingSnapshotRepositoryInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function writeSnapshotForToday(): int;
}
