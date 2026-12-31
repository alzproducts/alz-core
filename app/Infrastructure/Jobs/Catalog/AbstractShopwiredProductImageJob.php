<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Catalog;

use App\Domain\ValueObjects\IntId;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\AddLogContext;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * A job that changes a product's images in ShopWired.
 */
abstract class AbstractShopwiredProductImageJob extends AbstractJob implements ShouldBeUniqueUntilProcessing
{
    private const int OVERLAP_RELEASE_SECONDS = 10;

    // intentional: outlives $timeout, so a crashed worker's lock frees itself without cutting a live job short.
    private const int OVERLAP_LOCK_EXPIRE_SECONDS = 120;

    public int $timeout = 110;

    public int $uniqueFor = 4 * 3600;

    public function __construct(
        public readonly Uuid $imageId,
        public readonly IntId $productId,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Default->value);
    }

    /**
     * A waiting job works from the image's state when it runs, so a second one has nothing to add.
     */
    public function uniqueId(): string
    {
        return $this->imageId->value;
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Change;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [Vendor::Shopwired];
    }

    /**
     * Each of these jobs changes the positions of the product's other images, so they share one lock.
     */
    public static function oneJobPerProduct(IntId $productId): WithoutOverlapping
    {
        return new WithoutOverlapping("shopwired-product-images:{$productId->value}")->shared();
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [
            new AddLogContext(['image_id' => $this->imageId->value]),
            self::oneJobPerProduct($this->productId)
                ->releaseAfter(self::OVERLAP_RELEASE_SECONDS)
                ->expireAfter(self::OVERLAP_LOCK_EXPIRE_SECONDS),
        ];
    }

    /** @return list<object> */
    protected function innerMiddleware(): array
    {
        return [
            ServiceRateLimiter::shopwiredApiBulk(),
        ];
    }
}
