<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture\Fixtures\DomainPurityRule\Domain;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Str;

final class Impure
{
    public function reads(): array
    {
        return [
            new DateTimeImmutable(),
            new DateTimeImmutable('now'),
            CarbonImmutable::now(),
            \time(),
            \date('Y'),
            \random_int(1, 9),
            Str::uuid(),
            \getenv('APP_ENV'),
            \file_get_contents('/etc/hosts'),
            \curl_init(),
            \date_create_immutable(),
            $_ENV['APP_ENV'],
            $_SERVER['HOME'],
        ];
    }
}
