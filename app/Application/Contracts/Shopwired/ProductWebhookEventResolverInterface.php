<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Domain\Catalog\Product\Enums\ProductWebhookIntent;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

interface ProductWebhookEventResolverInterface
{
    /**
     * @throws InvalidApiResponseException
     */
    public function resolve(string $topic): ProductWebhookIntent;
}
