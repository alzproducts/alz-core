<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Support;

final class LinnworksMinimumLevel
{
    private const int NOT_SET = -1;

    private function __construct() {}

    public static function decode(?int $stored): ?int
    {
        return $stored === null || $stored <= self::NOT_SET ? null : $stored;
    }
}
