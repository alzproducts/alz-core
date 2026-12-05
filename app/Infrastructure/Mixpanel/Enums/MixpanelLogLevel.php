<?php

declare(strict_types=1);

namespace App\Infrastructure\Mixpanel\Enums;

enum MixpanelLogLevel: string
{
    case Info = 'info';
    case Debug = 'debug';
}
