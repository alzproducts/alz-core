<?php

declare(strict_types=1);

namespace Tests\Advanced\ProductUpdates;

/**
 * What goes wrong with one try at an update, which reads the product and then writes it. It lasts through the retries that
 * alz-core makes within the try.
 */
enum UpdateFault: string
{
    case ReadFails = 'read fails';

    case WriteRefused = 'write refused';

    case WriteNotSaved = 'no answer to the write, not saved';

    case AnswerLost = 'no answer to the write, saved';

    public function savesTheChange(): bool
    {
        return $this === self::AnswerLost;
    }
}
