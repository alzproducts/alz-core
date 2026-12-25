<?php

declare(strict_types=1);

namespace Tests\Advanced\VariantSkus;

/**
 * What goes wrong with one call to a vendor.
 */
enum CallFault: string
{
    case Refused = 'refused';

    case RefusedAlthoughSaved = 'refused although saved';

    case LoginExpired = 'login expired';

    case LoginExpiredAlthoughSaved = 'login expired although saved';

    case NotFound = 'not found';

    case NotFoundAlthoughSaved = 'not found although saved';

    case UnreadableAnswer = 'unreadable answer';

    case NotSaved = 'no answer, not saved';

    case AnswerLost = 'no answer, saved';

    case StaffSkuSaved = 'no answer, not saved, and staff gave it another SKU';

    public function savesTheChange(): bool
    {
        return match ($this) {
            self::RefusedAlthoughSaved, self::LoginExpiredAlthoughSaved, self::NotFoundAlthoughSaved, self::UnreadableAnswer,
            self::AnswerLost => true,
            self::Refused, self::LoginExpired, self::NotFound, self::NotSaved, self::StaffSkuSaved => false,
        };
    }
}
