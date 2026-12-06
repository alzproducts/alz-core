<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture\Fixtures\DomainPurityRule\Domain;

use Carbon\CarbonImmutable;
use DateTimeImmutable;

final class Pure
{
    public function reads(int $timestamp): array
    {
        return [
            new DateTimeImmutable('2024-01-31'),
            CarbonImmutable::parse('2024-01-31'),
            \date('Y', $timestamp),
            \mb_strtolower('ABC'),
        ];
    }
}
