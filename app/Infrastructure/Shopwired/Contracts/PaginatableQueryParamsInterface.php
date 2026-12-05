<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Contracts;

/**
 * @internal
 */
interface PaginatableQueryParamsInterface
{
    public function getCount(): int;

    public function nextPage(): static;

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array;
}
