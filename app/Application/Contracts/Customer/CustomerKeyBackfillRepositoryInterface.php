<?php

declare(strict_types=1);

namespace App\Application\Contracts\Customer;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\InvalidConfigurationException;

interface CustomerKeyBackfillRepositoryInterface
{
    /**
     * @return int how many stored orders gained a key
     *
     * @throws DatabaseExceptionInterface
     * @throws InvalidConfigurationException when no key secret is configured
     */
    public function fillMissing(): int;
}
