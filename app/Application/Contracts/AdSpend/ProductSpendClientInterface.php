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
     * The most days one fetch may span, so a sync holds at most one window's rows in memory at a time.
     *
     * @return positive-int
     */
    public function fetchWindowDays(): int;

    /**
     * @return list<ProductDailySpendDTO>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function getProductDailySpend(DateRange $range): array;
}
