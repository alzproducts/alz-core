<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Enums;

use App\Domain\Exceptions\Data\InvalidEnumValueException;

enum ProductInclude: string
{
    case Variations = 'variations';
    case Description = 'description';
    case CategoryIds = 'category_ids';
    case CustomFields = 'custom_fields';
    case Filters = 'filters';
    case SaleSettings = 'sale_settings';
    case Suppliers = 'suppliers';
    case Inventory = 'inventory';
    case Stock = 'stock';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return \array_map(
            static fn(self $case): string => $case->value,
            self::cases(),
        );
    }

    /**
     * @throws InvalidEnumValueException
     */
    public static function fromValue(string $value): self
    {
        return self::tryFrom($value)
            ?? throw InvalidEnumValueException::invalidBackingValue(self::class, $value);
    }
}
