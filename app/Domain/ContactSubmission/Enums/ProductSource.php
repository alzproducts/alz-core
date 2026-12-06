<?php

declare(strict_types=1);

namespace App\Domain\ContactSubmission\Enums;

use App\Domain\Exceptions\Data\InvalidEnumValueException;

enum ProductSource: string
{
    case RecentlyViewed = 'recently_viewed';
    case RecentlyOrdered = 'recently_ordered';

    public function label(): string
    {
        return match ($this) {
            self::RecentlyViewed => 'Recently Viewed',
            self::RecentlyOrdered => 'Recently Ordered',
        };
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
