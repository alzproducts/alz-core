<?php

declare(strict_types=1);

namespace App\Application\QuickBooks\OrderSync\DTOs;

final readonly class CustomerMatchDTO
{
    /**
     * @param non-empty-string      $id
     * @param non-empty-string|null $salesTermRef
     * @param string|null           $currency
     */
    public function __construct(
        public string $id,
        public string $displayName,
        public ?string $salesTermRef,
        public ?string $currency,
    ) {}
}
