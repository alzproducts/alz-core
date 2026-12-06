<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Application\Shopwired\DTOs\WebhookBrandResultDTO;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

interface BrandWebhookParserInterface
{
    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidApiResponseException
     */
    public function parseBrand(array $data): WebhookBrandResultDTO;
}
