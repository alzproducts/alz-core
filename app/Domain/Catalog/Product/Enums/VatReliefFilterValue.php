<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Enums;

use App\Domain\Catalog\Product\Contracts\ShopwiredFilterValueInterface;
use App\Domain\Exceptions\Data\InvalidEnumValueException;

enum VatReliefFilterValue: string implements ShopwiredFilterValueInterface
{
    case Yes = 'Yes';

    /**
     * @throws InvalidEnumValueException
     */
    public static function fromString(string $value): self
    {
        return self::tryFrom($value)
            ?? throw InvalidEnumValueException::invalidBackingValue(self::class, $value);
    }

    /**
     * @return list<self>
     *
     * @throws InvalidEnumValueException
     */
    public static function fromPostgresArray(string $pgArray): array
    {
        $trimmed = \mb_trim($pgArray, '{}');

        if ($trimmed === '') {
            return [];
        }

        return \array_map(self::fromString(...), \explode(',', $trimmed));
    }
}
