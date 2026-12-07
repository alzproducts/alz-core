<?php

declare(strict_types=1);

namespace App\Domain\Shared\Validation\Contracts;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

interface ValidatorInterface
{
    /**
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function validate(): DescribableValidationResultInterface;
}
