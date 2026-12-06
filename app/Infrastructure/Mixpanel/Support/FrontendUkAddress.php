<?php

declare(strict_types=1);

namespace App\Infrastructure\Mixpanel\Support;

final class FrontendUkAddress
{
    public const array COUNTRIES = [
        'United Kingdom',
        'Jersey',
        'Isle of Man',
        'Guernsey',
        'Isle of Wight',
    ];

    public static function isUkAddress(string $country): bool
    {
        return \in_array($country, self::COUNTRIES, true);
    }
}
