<?php

declare(strict_types=1);

namespace App\Application\Contracts\AdSpend;

use App\Application\AdSpend\DTOs\ProductDailySpendDTO;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\ValueObjects\DateRange;

interface ProductSpendClientInterface
{
    public function platform(): AdPlatform;

    /**
     * @return list<ProductDailySpendDTO>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function getProductDailySpend(DateRange $range): array;
}
