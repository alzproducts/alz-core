<?php

declare(strict_types=1);

namespace App\Application\Contracts\OrderRefund;

use App\Application\OrderRefund\DTOs\LinnworksRefundDTO;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotFoundException;
use App\Domain\ValueObjects\Guid;

interface LinnworksRefundClientInterface
{
    /**
     * @return list<LinnworksRefundDTO> refunds booked on ShopWired orders and not yet made, newest first
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function booked(): array;

    /**
     * @return LinnworksRefundDTO|null null when Linnworks has no such refund
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function find(int $refundId): ?LinnworksRefundDTO;

    /**
     * @return list<LinnworksRefundDTO> made or not
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function onOrder(Guid $orderId): array;

    /**
     * Marks the refund as made in Linnworks.
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws ResourceNotFoundException
     */
    public function action(int $refundId, Guid $orderId): void;
}
