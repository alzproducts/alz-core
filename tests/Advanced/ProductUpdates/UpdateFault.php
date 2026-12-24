<?php

declare(strict_types=1);

namespace Tests\Advanced\ProductUpdates;

use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;

/**
 * What goes wrong with one try at an update, which reads the product and then writes it.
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

    public function failure(): AbstractApiException
    {
        return $this === self::WriteRefused
            ? new InvalidApiRequestException('Shopwired')
            : new ExternalServiceUnavailableException('Shopwired');
    }
}
