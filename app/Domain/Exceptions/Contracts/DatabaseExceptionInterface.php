<?php

declare(strict_types=1);

namespace App\Domain\Exceptions\Contracts;

use App\Domain\Exceptions\Api\DatabaseUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

/**
 * @phpstan-sealed DatabaseUnavailableException|DatabaseOperationFailedException|DuplicateRecordException
 */
interface DatabaseExceptionInterface extends ContextualExceptionInterface {}
