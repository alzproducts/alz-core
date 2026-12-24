<?php

declare(strict_types=1);

namespace App\Application\Shopwired\Results;

use App\Application\Shopwired\Enums\ShopwiredPassthroughFailure;

final readonly class ShopwiredPassthroughFailureResult
{
    public function __construct(
        public ShopwiredPassthroughFailure $failure,
        public ?int $retryAfterSeconds = null,
    ) {}
}
