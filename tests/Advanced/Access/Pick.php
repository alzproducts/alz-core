<?php

declare(strict_types=1);

namespace Tests\Advanced\Access;

use OutOfRangeException;

final class Pick
{
    /**
     * @template T
     *
     * @param list<T> $variants
     *
     * @return T the variant a generated number stands for
     */
    public static function from(array $variants, int $code): mixed
    {
        return $variants[$code % \count($variants)] ?? throw new OutOfRangeException("No variant {$code}");
    }
}
