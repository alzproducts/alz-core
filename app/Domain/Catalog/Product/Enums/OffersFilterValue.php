<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Enums;

use App\Domain\Exceptions\Data\InvalidEnumValueException;

enum OffersFilterValue: string
{
    case OnSale = 'On Sale';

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
    public static function fromJsonArray(string $json): array
    {
        return \array_map(self::fromString(...), self::slotValuesFromJson($json));
    }

    /**
     * Every value in the slot as plain text: "On Sale" plus siblings such as "Free Delivery" that
     * admins maintain in ShopWired.
     *
     * @return list<string>
     *
     * @throws InvalidEnumValueException
     */
    public static function slotValuesFromJson(string $json): array
    {
        $decoded = \json_decode($json, associative: true);

        if (! \is_array($decoded)) {
            throw InvalidEnumValueException::invalidBackingValue(self::class, $json);
        }

        return \array_map(
            static fn(mixed $value): string => \is_string($value)
                ? $value
                : throw InvalidEnumValueException::invalidBackingValue(self::class, $json),
            \array_values($decoded),
        );
    }
}
