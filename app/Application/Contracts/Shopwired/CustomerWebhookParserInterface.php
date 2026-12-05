<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Application\Shopwired\DTOs\WebhookCustomerResultDTO;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

interface CustomerWebhookParserInterface
{
    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidApiResponseException
     */
    public function parseCustomer(array $data): WebhookCustomerResultDTO;
}
