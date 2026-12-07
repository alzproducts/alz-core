<?php

declare(strict_types=1);

namespace App\Infrastructure\Contracts;

use App\Domain\Exceptions\Api\InvalidApiResponseException;

/**
 * @internal
 */
interface DomainConvertibleInterface
{
    /**
     * @throws InvalidApiResponseException
     */
    public function toDomain(): object;
}
