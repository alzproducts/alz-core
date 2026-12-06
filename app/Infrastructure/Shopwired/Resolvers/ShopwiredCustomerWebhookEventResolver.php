<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Resolvers;

use App\Application\Contracts\Shopwired\CustomerWebhookEventResolverInterface;
use App\Domain\Customer\Enums\CustomerWebhookIntent;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

final class ShopwiredCustomerWebhookEventResolver implements CustomerWebhookEventResolverInterface
{
    /** @throws InvalidApiResponseException */
    public function resolve(string $topic): CustomerWebhookIntent
    {
        return match ($topic) {
            'customer.created', 'customer.updated' => CustomerWebhookIntent::Sync,
            'customer.deleted' => CustomerWebhookIntent::Deleted,
            default => throw new InvalidApiResponseException(
                'ShopWired',
                "Unrecognised customer webhook topic: '{$topic}'",
            ),
        };
    }
}
