<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

enum TaxType: string
{
    case Inclusive = 'inclusive';

    case Exclusive = 'exclusive';

    case ZeroRated = 'zero_rated';

    public function hasTax(): bool
    {
        return $this !== self::ZeroRated;
    }
}
