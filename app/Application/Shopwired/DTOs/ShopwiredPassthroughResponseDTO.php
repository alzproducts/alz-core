<?php

declare(strict_types=1);

namespace App\Application\Shopwired\DTOs;

final readonly class ShopwiredPassthroughResponseDTO
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public int $status,
        public string $body,
        public array $headers,
    ) {}
}
