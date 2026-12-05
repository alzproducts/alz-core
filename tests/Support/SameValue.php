<?php

declare(strict_types=1);

namespace Tests\Support;

use DateTimeInterface;
use PHPUnit\Framework\Assert;
use UnitEnum;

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
