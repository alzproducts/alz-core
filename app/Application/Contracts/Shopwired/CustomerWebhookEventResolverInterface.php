<?php

declare(strict_types=1);

namespace App\Application\Contracts\Shopwired;

use App\Domain\Customer\Enums\CustomerWebhookIntent;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

interface CustomerWebhookEventResolverInterface
{
    /**
     * @throws InvalidApiResponseException
     */
    public function resolve(string $topic): CustomerWebhookIntent;
}
