<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Domain\Catalog\Order\Enums\OrderWebhookIntent;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

interface OrderWebhookEventResolverInterface
{
    /**
     * @throws InvalidApiResponseException
     */
    public function resolve(string $topic): OrderWebhookIntent;
}
