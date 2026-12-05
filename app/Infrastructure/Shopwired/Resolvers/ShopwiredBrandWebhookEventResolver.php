<?php

declare(strict_types=1);

namespace App\Infrastructure\Shopwired\Resolvers;

use App\Application\Contracts\Shopwired\BrandWebhookEventResolverInterface;
use App\Domain\Catalog\Brand\Enums\BrandWebhookIntent;
use App\Domain\Exceptions\Api\InvalidApiResponseException;

final class ShopwiredBrandWebhookEventResolver implements BrandWebhookEventResolverInterface
{
    /** @throws InvalidApiResponseException */
    public function resolve(string $topic): BrandWebhookIntent
    {
        return match ($topic) {
            'brand.created', 'brand.updated' => BrandWebhookIntent::Sync,
            'brand.deleted' => BrandWebhookIntent::Deleted,
            default => throw new InvalidApiResponseException(
                'ShopWired',
                "Unrecognised brand webhook topic: '{$topic}'",
            ),
        };
    }
}
