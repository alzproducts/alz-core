<?php

declare(strict_types=1);

namespace App\Application\Catalog\Commands;

use App\Domain\ValueObjects\IntId;

final readonly class ProductFilterChangeCommand
{
    /**
     * @param list<string> $desiredFilterValues
     */
    public function __construct(
        public IntId $productId,
        public int $optionNo,
        public array $desiredFilterValues,
    ) {}

    /** @return list<string>|null */
    public function filterValuesForDispatch(): ?array
    {
        return $this->desiredFilterValues === [] ? null : $this->desiredFilterValues;
    }
}
