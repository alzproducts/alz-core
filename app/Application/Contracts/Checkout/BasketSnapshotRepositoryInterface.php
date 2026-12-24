<?php

declare(strict_types=1);

namespace App\Application\Contracts\Checkout;

use App\Application\Checkout\Commands\BasketSnapshotCommand;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface BasketSnapshotRepositoryInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function save(BasketSnapshotCommand $snapshot): string;
}
