<?php

declare(strict_types=1);

namespace App\Infrastructure\Contracts;

use Override;

/**
 * @template TDomain of object
 *
 * @internal
 */
interface EloquentDomainMappableInterface extends DomainConvertibleInterface
{
    /**
     * Redeclared so models do not inherit the API-response throws of DomainConvertibleInterface.
     *
     * @throws void
     */
    #[Override]
    public function toDomain(): object;

    /**
     * @param TDomain $entity
     *
     * @return array<string, mixed>
     */
    public static function fromDomainAttributes(object $entity): array;
}
