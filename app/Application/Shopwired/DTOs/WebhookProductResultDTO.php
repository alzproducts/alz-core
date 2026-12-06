<?php

declare(strict_types=1);

namespace App\Application\Shopwired\DTOs;

use App\Domain\Catalog\Product\ValueObjects\Product;

final readonly class WebhookProductResultDTO
{
    /**
     * @param list<string> $presentEmbeds
     */
    public function __construct(
        public Product $product,
        public array $presentEmbeds,
    ) {}
}
