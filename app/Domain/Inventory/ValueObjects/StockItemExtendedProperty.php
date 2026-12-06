<?php

declare(strict_types=1);

namespace App\Domain\Inventory\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class StockItemExtendedProperty
{
    public function __construct(
        public string $rowId,
        public string $name,
        public string $value,
        public string $type,
    ) {
        Assert::notEmpty($rowId, 'Row ID cannot be empty');
        Assert::notEmpty($name, 'Property name cannot be empty');
    }

    public function hasValue(): bool
    {
        return $this->value !== '';
    }
}
