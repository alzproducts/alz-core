<?php

declare(strict_types=1);

namespace Tests\Advanced\ProductUpdates;

/**
 * One try at an update: the product just before it, what the rule says the try leaves, and what it left.
 */
final readonly class UpdateAttempt
{
    public function __construct(
        public ShopProduct $before,
        public ShopProduct $expected,
        public ShopProduct $after,
    ) {}
}
