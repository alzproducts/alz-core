<?php

declare(strict_types=1);

namespace App\DevTools\PHPStan\Rules\Architecture\Fixtures\MonthWindowRule;

use Carbon\CarbonImmutable;

final class Windows
{
    public function windows(CarbonImmutable $date): array
    {
        return [
            $date->startOfMonth()->subMonths(3),
            $date->subMonths(3),
            $date->subMonth(),
            $date->subMonthsNoOverflow(2),
            $date->subDays(30),
            $date->modify('-1 month'),
            $date->modify('first day of -1 month'),
            $date->modify('+1 month'),
        ];
    }
}
