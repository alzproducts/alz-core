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

    case NotFound = 'not found';

    case UnreadableAnswer = 'unreadable answer';

    case NotSaved = 'no answer, not saved';

    case AnswerLost = 'no answer, saved';

    public function savesTheChange(): bool
    {
        return match ($this) {
            self::RefusedAlthoughSaved, self::UnreadableAnswer, self::AnswerLost => true,
            self::Refused, self::LoginExpired, self::NotFound, self::NotSaved => false,
        };
    }
}
