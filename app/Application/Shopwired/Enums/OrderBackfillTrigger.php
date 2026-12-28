<?php

declare(strict_types=1);

namespace App\Application\Shopwired\Enums;

enum OrderBackfillTrigger
{
    case Command;
    case MonthlySchedule;
}
