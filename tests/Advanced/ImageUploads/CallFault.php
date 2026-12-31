<?php

declare(strict_types=1);

namespace Tests\Advanced\ImageUploads;

enum CallFault: string
{
    case Unavailable = 'no answer, not carried out';

    case AnswerLost = 'no answer, carried out';

    case UnreadableAnswer = 'unreadable answer';

    case Refused = 'refused';

    case LoginExpired = 'login expired';

    case DiedBefore = 'worker died before it';

    case DiedAfter = 'worker died after it';

    public function carriesOutTheCall(): bool
    {
        return match ($this) {
            self::AnswerLost, self::UnreadableAnswer, self::DiedAfter => true,
            self::Unavailable, self::Refused, self::LoginExpired, self::DiedBefore => false,
        };
    }
}
