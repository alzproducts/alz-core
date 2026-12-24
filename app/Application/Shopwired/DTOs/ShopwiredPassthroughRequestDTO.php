<?php

declare(strict_types=1);

namespace App\Application\Shopwired\DTOs;

final readonly class ShopwiredPassthroughRequestDTO
{
    /**
     * @param string $path Still percent-encoded, with no leading slash
     * @param string $query As received, without the question mark
     */
    public function __construct(
        public string $method,
        public string $path,
        public string $query,
        public string $body,
        public ?string $contentType,
    ) {}
}
