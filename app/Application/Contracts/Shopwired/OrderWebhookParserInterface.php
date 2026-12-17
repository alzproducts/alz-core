<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Application\Shopwired\DTOs\WebhookOrderRefundDeletedDTO;
use App\Application\Shopwired\DTOs\WebhookOrderRefundResultDTO;
use App\Domain\Catalog\Order\ValueObjects\Order;
use App\Domain\Catalog\Order\ValueObjects\OrderStatus;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

interface OrderWebhookParserInterface
{
    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidApiResponseException
     */
    public function parseOrder(array $data): ?Order;

    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidApiResponseException
     */
    public function parseOrderStatus(array $data): OrderStatus;

    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidApiResponseException
     */
    public function parseOrderRefund(array $data): WebhookOrderRefundResultDTO;

    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidApiResponseException
     */
    public function parseRefundDeleted(array $data): WebhookOrderRefundDeletedDTO;
}
