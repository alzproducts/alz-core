<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\Catalog\Product\ValueObjects\ProductRating;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use InvalidArgumentException;
use RuntimeException;

interface ReviewsIoClientInterface
{
    /**
     * @param string|array<string> $skus
     *
     * @return list<ProductRating>
     *
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiResponseException
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function getProductRatingBatch(array|string $skus): array;

    /**
     * @throws RuntimeException
     */
    public function acceptsSku(string $sku): bool;

    /**
     * @throws ExternalServiceUnavailableException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws ResourceNotFoundException
     */
    public function verifyConnectivity(): void;
}
