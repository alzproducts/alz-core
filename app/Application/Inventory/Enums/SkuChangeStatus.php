<?php

declare(strict_types=1);

namespace App\Application\Inventory\Enums;

enum SkuChangeStatus: string
{
    case Started = 'started';

    case LinnworksRenamed = 'linnworks_renamed';

    case Completed = 'completed';

    /** Linnworks refused the rename, so neither system changed. */
    case Failed = 'failed';

    /** ShopWired failed and Linnworks was put back to the old SKU. */
    case Undone = 'undone';

    case UndoFailed = 'undo_failed';

    /** ShopWired's answer was unclear and it could not be read back. */
    case Unconfirmed = 'unconfirmed';

    /** Never reached a final status within the time limit. */
    case Stuck = 'stuck';

    /** Written before statuses existed. */
    case Unknown = 'unknown';

    /**
     * @return list<self>
     */
    public static function inProgress(): array
    {
        return [self::Started, self::LinnworksRenamed];
    }
}
