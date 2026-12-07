<?php

declare(strict_types=1);

namespace App\Infrastructure\RuleFixture;

use InvalidArgumentException;

final class OutsideDomain
{
    public function invalid(string $value): never
    {
        throw new InvalidArgumentException("Invalid value: {$value}");
    }
}
