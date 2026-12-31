<?php

declare(strict_types=1);

namespace Tests\Advanced\SkuRename;

use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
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

    case LocalProducts = 'Local products';

    case Database = 'Database';

    public function refusal(): InvalidApiRequestException|DatabaseOperationFailedException
    {
        return match ($this) {
            self::LocalProducts, self::Database => new DatabaseOperationFailedException($this->value, 'Refused'),
            self::Linnworks, self::ShopwiredProducts, self::ShopwiredUpdates => new InvalidApiRequestException($this->value, 'Refused'),
        };
    }

    public function notFound(): ResourceNotFoundException|ResourceNotAvailableException|RecordNotFoundException|DatabaseOperationFailedException
    {
        return match ($this) {
            self::Linnworks => new ResourceNotFoundException($this->value, 'stock item', 'missing'),
            self::ShopwiredProducts, self::ShopwiredUpdates => new ResourceNotAvailableException($this->value, 'product', 'missing'),
            self::LocalProducts => new RecordNotFoundException('product', 'missing'),
            self::Database => new DatabaseOperationFailedException($this->value, 'Not found'),
        };
    }

    public function expiredLogin(): AuthenticationExpiredException|DatabaseOperationFailedException
    {
        return match ($this) {
            self::LocalProducts, self::Database => new DatabaseOperationFailedException($this->value, 'Login expired'),
            self::Linnworks, self::ShopwiredProducts, self::ShopwiredUpdates => new AuthenticationExpiredException($this->value),
        };
    }

    public function unreadableAnswer(): InvalidApiResponseException|InvalidApiRequestException|DatabaseOperationFailedException
    {
        return match ($this) {
            self::Linnworks, self::ShopwiredProducts => new InvalidApiResponseException($this->value),
            self::ShopwiredUpdates, self::LocalProducts, self::Database => $this->refusal(),
        };
    }

    public function noAnswer(): ExternalServiceUnavailableException
    {
        return new ExternalServiceUnavailableException($this->value);
    }
}
