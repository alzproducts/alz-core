<?php

declare(strict_types=1);

namespace Tests\Advanced\SkuRename;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;

enum CalledSystem: string
{
    case Linnworks = 'Linnworks';

    case Shopwired = 'Shopwired';

    case Database = 'Database';

    public function refusal(): InvalidApiRequestException|DatabaseOperationFailedException
    {
        return $this === self::Database
            ? new DatabaseOperationFailedException('sku change', 'Refused')
            : new InvalidApiRequestException($this->value, 'Refused');
    }

    public function notFound(): ResourceNotFoundException|ResourceNotAvailableException|DatabaseOperationFailedException
    {
        return match ($this) {
            self::Linnworks => new ResourceNotFoundException($this->value, 'stock item', 'missing'),
            self::Shopwired => new ResourceNotAvailableException($this->value, 'product', 'missing'),
            self::Database => new DatabaseOperationFailedException('sku change', 'Not found'),
        };
    }

    public function noAnswer(): ExternalServiceUnavailableException
    {
        return new ExternalServiceUnavailableException($this->value);
    }
}
