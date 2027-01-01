<?php

declare(strict_types=1);

namespace App\Application\Contracts\OrderRefund;

use App\Application\OrderRefund\Results\RefundSendResult;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\ResourceNotAvailableException;
use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use App\Domain\OrderRefund\ValueObjects\RefundableOrder;
use App\Domain\OrderRefund\ValueObjects\RefundTag;

interface ShopwiredRefundClientInterface
{
    /**
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException when the order comes back without its refunds
     * @throws ResourceNotAvailableException
     */
    public function readOrder(int $orderExternalId): RefundableOrder;

    /**
     * Sends one request and never a second. Every failure comes back as an outcome.
     */
    public function createRefund(int $orderExternalId, PenceAmount $amount, RefundTag $tag): RefundSendResult;

    /**
     * Sets the order's status and has ShopWired email the customer. Sends one request.
     *
     * @throws AuthenticationExpiredException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidApiRequestException
     * @throws ResourceNotAvailableException
     */
    public function setStatus(int $orderExternalId, int $statusId): void;
}
