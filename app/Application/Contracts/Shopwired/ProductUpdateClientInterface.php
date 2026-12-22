<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Domain\Catalog\Product\ValueObjects\FilterValueChange;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;

interface ProductUpdateClientInterface
{
    /**
     * @param array<string, string|int|bool|list<string>|list<int>|null> $customFields
     *
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function updateCustomFields(int $productId, array $customFields): void;

    /**
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     */
    public function updateComparePrice(int $productId, ?float $comparePrice): void;

    /**
     * Each slot is replaced by a list, removed by null, or has one value changed by a FilterValueChange.
     *
     * @param array<int, list<string>|FilterValueChange|null> $filters
     *
     * @throws ResourceNotAvailableException
     * @throws InvalidApiRequestException
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     */
    public function updateFilters(int $productId, array $filters): void;
}
