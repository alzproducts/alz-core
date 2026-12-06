<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Support;

use Spatie\LaravelData\Mappers\NameMapper;

final class PascalCaseMapper implements NameMapper
{
    public function map(int|string $name): int|string
    {
        if (\is_int($name)) {
            return $name;
        }

        return \ucfirst($name);
    }
}
