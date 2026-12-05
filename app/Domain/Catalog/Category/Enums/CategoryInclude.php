<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Category\Enums;

use App\Domain\Exceptions\Data\InvalidEnumValueException;

enum CategoryInclude: string
{
    case Description = 'description';
    case Description2 = 'description2';
    case ParentIds = 'parent_ids';
    case CustomFields = 'custom_fields';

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
