<?php

declare(strict_types=1);

namespace App\Infrastructure\Contracts;

/**
 * @internal
 */
interface DtoConvertibleInterface
{
    public function toDto(): object;
}
