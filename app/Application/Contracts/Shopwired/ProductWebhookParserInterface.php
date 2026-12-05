<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Application\Shopwired\DTOs\StockChangeDTO;
use App\Application\Shopwired\DTOs\WebhookProductResultDTO;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

interface ProductWebhookParserInterface
{
    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidApiResponseException
     */
    public function parseProduct(array $data): WebhookProductResultDTO;

    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidApiResponseException
     */
    public function parseStockChange(array $data): StockChangeDTO;
}
