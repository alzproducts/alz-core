<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksTokens;

enum StepFault: string
{
    case LockMissed = 'lock not acquired';

    case IntuitDown = 'Intuit unreachable, nothing done';

    case AnswerLost = 'Intuit acted, answer lost';

    case ConnectionNotStored = 'connection row not written';

    case CacheNotWritten = 'token cache not written';

    public function losesTheNewestRefreshToken(): bool
    {
        return $this === self::AnswerLost || $this === self::ConnectionNotStored;
    }
}
