<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Domain\Catalog\Product\Commands\UpdateRetailPriceCommand;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface ProductExtraDataRepositoryInterface
{
    /**
     * @param list<UpdateRetailPriceCommand> $commands
     *
     * @throws DatabaseExceptionInterface
     */
    public function upsertRrpBulk(array $commands): void;
}
