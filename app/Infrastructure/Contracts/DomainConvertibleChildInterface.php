<?php

declare(strict_types=1);

namespace App\Infrastructure\Contracts;

/**
 * @internal
 */
interface DomainConvertibleChildInterface
{
    public function toDomain(int|string $parentId): object;
}
