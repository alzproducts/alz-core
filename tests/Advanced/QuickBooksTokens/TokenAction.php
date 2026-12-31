<?php

declare(strict_types=1);

namespace Tests\Advanced\QuickBooksTokens;

enum TokenAction: string
{
    case Connect = 'connect';

    case AskForToken = 'ask for an access token';

    case WeeklyRefresh = 'weekly refresh';

    case Disconnect = 'disconnect';

    case ForcedDisconnect = 'forced disconnect';
}
