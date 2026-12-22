<?php

declare(strict_types=1);

namespace App\Application\Contracts\AdSpend;

use App\Application\AdSpend\DTOs\ProductDailySpendDTO;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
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
     * The IANA time zone whose days the platform's spend dates are, or null when the client does not read it.
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function reportTimeZone(): ?string;

    /**
     * @return list<ProductDailySpendDTO>
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     */
    public function getProductDailySpend(DateRange $range): array;
}
