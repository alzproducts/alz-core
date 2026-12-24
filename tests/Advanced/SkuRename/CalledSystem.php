<?php

declare(strict_types=1);

namespace Tests\Advanced\SkuRename;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;

/**
 * Turns a fault into an exception the called contract declares.
 */
enum CalledSystem: string
{
    case Linnworks = 'Linnworks';

    case ShopwiredProducts = 'Shopwired products';

    case ShopwiredUpdates = 'Shopwired updates';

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
            self::ShopwiredProducts, self::ShopwiredUpdates => new ResourceNotAvailableException($this->value, 'product', 'missing'),
            self::Database => new DatabaseOperationFailedException('sku change', 'Not found'),
        };
    }

    public function expiredLogin(): AuthenticationExpiredException|DatabaseOperationFailedException
    {
        return $this === self::Database
            ? new DatabaseOperationFailedException('sku change', 'Login expired')
            : new AuthenticationExpiredException($this->value);
    }

    public function unreadableAnswer(): InvalidApiResponseException|InvalidApiRequestException|DatabaseOperationFailedException
    {
        return match ($this) {
            self::Linnworks, self::ShopwiredProducts => new InvalidApiResponseException($this->value),
            self::ShopwiredUpdates, self::Database => $this->refusal(),
        };
    }

    public function noAnswer(): ExternalServiceUnavailableException
    {
        return new ExternalServiceUnavailableException($this->value);
    }
}
