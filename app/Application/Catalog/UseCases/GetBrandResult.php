<?php

declare(strict_types=1);

namespace App\Application\Catalog\UseCases;

use App\Domain\Catalog\Brand\Enums\BrandInclude;
use App\Domain\Catalog\Brand\ValueObjects\BrandView;

final readonly class GetBrandResult
{
    /**
     * @param list<BrandInclude> $includes
     * @param bool $description2AdminOnly True when a `description_2` brand definition is admin-only;
     *                                    always false without the description include
     */
    public function __construct(
        public BrandView $brand,
        public array $includes,
        public bool $description2AdminOnly,
    ) {}

    public function hasInclude(BrandInclude $include): bool
    {
        return \in_array($include, $this->includes, true);
    }
}
