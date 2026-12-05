<?php

declare(strict_types=1);

namespace App\Infrastructure\Contracts;

/**
 * @template TDomain of object
 *
 * @internal
 */
interface EloquentDomainMappableInterface extends DomainConvertibleInterface
{
    /**
     * @param TDomain $entity
     *
     * @return array<string, mixed>
     */
    public static function fromDomainAttributes(object $entity): array;
}
