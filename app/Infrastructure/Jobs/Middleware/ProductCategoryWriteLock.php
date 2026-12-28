<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Middleware;

use App\Domain\ValueObjects\IntId;
use Illuminate\Queue\Middleware\WithoutOverlapping;

final class ProductCategoryWriteLock
{
    private const string KEY_PREFIX = 'shopwired-product-categories:';

    private const int RELEASE_SECONDS = 5;

    // intentional: outlives the jobs' $timeout, so a crashed worker's lock frees itself without cutting a live job short.
    private const int EXPIRE_SECONDS = 120;

    public static function forProduct(IntId $productId): WithoutOverlapping
    {
        return new WithoutOverlapping(self::KEY_PREFIX . $productId->value)
            // intentional: ShopWired takes a product's whole category list, so every job class that writes it shares this lock.
            ->shared()
            ->releaseAfter(self::RELEASE_SECONDS)
            ->expireAfter(self::EXPIRE_SECONDS);
    }
}
