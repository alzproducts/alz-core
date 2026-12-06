<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Domain\Catalog\Category\Enums\CategoryWebhookIntent;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

interface CategoryWebhookEventResolverInterface
{
    /** @throws InvalidApiResponseException */
    public function resolve(string $topic): CategoryWebhookIntent;
}
