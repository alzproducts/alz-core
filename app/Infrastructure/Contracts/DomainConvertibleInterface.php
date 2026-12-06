<?php

declare(strict_types=1);

namespace App\Infrastructure\Contracts;

/**
 * @internal
 */
interface DomainConvertibleInterface
{
    public function toDomain(): object;
}
