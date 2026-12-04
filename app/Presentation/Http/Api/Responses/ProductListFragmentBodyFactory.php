<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Responses;

use App\Application\Catalog\Results\ProductListEntryDTO;
use App\Application\Contracts\Catalog\ProductListFragmentBodyRendererInterface;
use Illuminate\Http\Request;
use Override;

/**
 * Renders a list entry with the same code the products list endpoint uses for a miss.
 */
final readonly class ProductListFragmentBodyFactory implements ProductListFragmentBodyRendererInterface
{
    public function __construct(private Request $request) {}

    #[Override]
    public function render(ProductListEntryDTO $entry): string
    {
        return ProductListResponseFactory::render($entry, $this->request);
    }
}
