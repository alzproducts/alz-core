<?php

declare(strict_types=1);

namespace App\Application\Shopwired\DTOs;

use App\Domain\Catalog\Brand\ValueObjects\Brand;

final readonly class WebhookBrandResultDTO
{
    /**
     * @param list<string> $presentEmbeds
     */
    public function __construct(
        public Brand $brand,
        public array $presentEmbeds,
    ) {}
}
