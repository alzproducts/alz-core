<?php

declare(strict_types=1);

namespace App\Presentation\RuleFixture;

use App\Domain\Shared\ValueObjects\DateFormat;
use DateTimeImmutable;

final class Dates
{
    private const string FORMAT = 'd/m/Y'; // error

    public static function own(DateTimeImmutable $date): string
    {
        return $date->format(self::FORMAT);
    }

    public static function withTime(DateTimeImmutable $date): string
    {
        return $date->format('d/m/Y H:i'); // error
    }

    public static function shared(DateTimeImmutable $date): string
    {
        return $date->format(DateFormat::DEFAULT_DATE_FORMAT);
    }

    public static function machine(DateTimeImmutable $date): string
    {
        return $date->format('Y-m-d');
    }
}
