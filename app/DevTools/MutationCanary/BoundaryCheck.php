<?php

declare(strict_types=1);

namespace App\DevTools\MutationCanary;

/**
 * Code under mutation for `make mutate-canary`; nothing else uses it.
 */
final class BoundaryCheck
{
    public static function isPositive(int $number): bool
    {
        return $number > 0;
    }
}
