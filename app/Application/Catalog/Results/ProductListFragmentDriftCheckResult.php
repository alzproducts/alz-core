<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

/**
 * Outcome of one drift check: the fragments compared, those reported and deleted as drifted, and the orphans swept.
 */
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
