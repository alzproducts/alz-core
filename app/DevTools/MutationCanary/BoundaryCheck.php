<?php

declare(strict_types=1);

namespace App\DevTools\MutationCanary;

// intentional: only `make mutate-canary` uses this class, as the code it mutates.
final class BoundaryCheck
{
    public static function isPositive(int $number): bool
    {
        return $number > 0;
    }
}
