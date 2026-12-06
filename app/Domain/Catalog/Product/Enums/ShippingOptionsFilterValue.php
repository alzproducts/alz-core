<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Enums;

use App\Domain\Catalog\Product\Contracts\ShopwiredFilterValueInterface;
use App\Domain\Exceptions\Data\InvalidEnumValueException;

enum ShippingOptionsFilterValue: string implements ShopwiredFilterValueInterface
{
    case NextDayDeliveryAvailable = 'Next Day Delivery Available';

    /** @throws InvalidEnumValueException */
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
        $decoded = \json_decode($json, associative: true);

        if (! \is_array($decoded)) {
            throw InvalidEnumValueException::invalidBackingValue(self::class, $json);
        }

        return \array_map(
            static fn(mixed $value): self => \is_string($value)
                ? self::fromString($value)
                : throw InvalidEnumValueException::invalidBackingValue(self::class, $json),
            \array_values($decoded),
        );
    }
}
