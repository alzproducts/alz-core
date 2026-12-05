<?php

declare(strict_types=1);

namespace App\Domain\Shared\ValueObjects;

final class DateFormat
{
    public const string DEFAULT_DATE_FORMAT = 'd/m/Y';

    public const string DEFAULT_DATE_TIME_FORMAT = 'd/m/Y H:i';

    public const string DEFAULT_DATE_TIME_SECONDS_FORMAT = 'd/m/Y H:i:s';
}
