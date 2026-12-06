<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

final readonly class ProductListFragmentDriftCheckResult
{
    /**
     * @param list<ProductListFragmentDTO> $drifted
     */
    public function __construct(
        public int $checked,
        public array $drifted,
        public int $orphansDeleted,
    ) {}
}
