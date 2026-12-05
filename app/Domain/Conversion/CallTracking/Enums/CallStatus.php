<?php

declare(strict_types=1);

namespace App\Domain\Conversion\CallTracking\Enums;

enum CallStatus: string
{
    case Initiated = 'initiated';
}
