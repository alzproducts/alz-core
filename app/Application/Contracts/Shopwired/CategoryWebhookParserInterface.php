<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Application\Shopwired\DTOs\WebhookCategoryResultDTO;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

interface CategoryWebhookParserInterface
{
    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidApiResponseException
     */
    public function parseCategory(array $data): WebhookCategoryResultDTO;
}
