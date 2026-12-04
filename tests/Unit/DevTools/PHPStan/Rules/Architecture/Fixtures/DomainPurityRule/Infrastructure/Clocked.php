<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture\Fixtures\DomainPurityRule\Infrastructure;

use DateTimeImmutable;

final class Clocked
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable();
    }
}
