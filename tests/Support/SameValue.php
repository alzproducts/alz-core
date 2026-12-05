<?php

declare(strict_types=1);

namespace Tests\Support;

use DateTimeInterface;
use PHPUnit\Framework\Assert;
use UnitEnum;

/**
 * Strict value comparison for objects, which `assertSame()` would compare by identity: objects reduce to their class
 * and property values, and dates to their instant, then compare with `assertSame()` so scalar types still count.
 */
final class SameValue
{
    public static function assert(mixed $expected, mixed $actual, string $message = ''): void
    {
        Assert::assertSame(self::reduce($expected), self::reduce($actual), $message);
    }

    private static function reduce(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('U.u');
        }

        if ($value instanceof UnitEnum) {
            return $value;
        }

        if (\is_object($value)) {
            return ['@class' => $value::class, '@properties' => self::reduce((array) $value)];
        }

        if (\is_array($value)) {
            return \array_map(self::reduce(...), $value);
        }

        return $value;
    }
}
