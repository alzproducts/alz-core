<?php

declare(strict_types=1);

namespace App\Application\Contracts\Customer;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\InvalidConfigurationException;

interface CustomerKeyBackfillRepositoryInterface
{
    /**
     * @return int how many stored orders gained a key
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidConfigurationException when no key secret is configured
     */
    public function fillMissing(): int;
}
