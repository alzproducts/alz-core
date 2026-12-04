<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Results\ProductListEntryDTO;

/**
 * Renders a product list entry to the exact JSON body the products list endpoint serves for it.
 */
interface ProductListFragmentBodyRendererInterface
{
    /**
     * @param ProductListEntryDTO $entry Carries its view
     */
    public function render(ProductListEntryDTO $entry): string;
}
