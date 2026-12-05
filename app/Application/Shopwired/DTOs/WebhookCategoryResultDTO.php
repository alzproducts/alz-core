<?php

declare(strict_types=1);

namespace App\Application\Shopwired\DTOs;

use App\Domain\Catalog\Category\ValueObjects\Category;

final readonly class WebhookCategoryResultDTO
{
    /**
     * @param list<string> $presentEmbeds
     */
    public function __construct(
        public Category $category,
        public array $presentEmbeds,
    ) {}
}
