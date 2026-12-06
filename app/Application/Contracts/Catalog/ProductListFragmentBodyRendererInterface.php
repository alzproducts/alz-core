<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\Results\ProductListEntryDTO;

interface ProductListFragmentBodyRendererInterface
{
    public function render(ProductListEntryDTO $entry): string;
}
