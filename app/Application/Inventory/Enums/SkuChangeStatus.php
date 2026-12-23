<?php

declare(strict_types=1);

namespace App\Application\Inventory\Enums;

enum SkuChangeStatus: string
{
    case Started = 'started';

    case LinnworksRenamed = 'linnworks_renamed';

    case Completed = 'completed';

    case Failed = 'failed';

    case Undone = 'undone';

    case UndoFailed = 'undo_failed';

    case Unconfirmed = 'unconfirmed';

    case Stuck = 'stuck';

    // intentional: rows from before statuses existed, whose real outcome cannot be recovered
    case Unknown = 'unknown';

    /**
     * @return list<self>
     */
    public static function inProgress(): array
    {
        return [self::Started, self::LinnworksRenamed];
    }
}
