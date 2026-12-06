<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\Enums;

use ValueError;

enum FreeDeliveryType: string
{
    case None = 'none';

    case Standard = 'Standard';

    case Express = 'Express';

    /**
     * @throws ValueError
     */
    public static function fromString(string $value): self
    {
        $normalized = \mb_strtolower(\mb_trim($value));

        return match ($normalized) {
            'none', '' => self::None,
            'standard' => self::Standard,
            'express' => self::Express,
            default => throw new ValueError("Invalid free delivery type: {$value}"),
        };
    }

    public function toStringOrEmpty(): string
    {
        return $this === self::None ? '' : $this->value;
    }

    public function isNone(): bool
    {
        return $this === self::None;
    }

    /**
     * @return list<string>
     */
    public static function selectableValues(): array
    {
        return [self::Standard->value, self::Express->value];
    }
}
