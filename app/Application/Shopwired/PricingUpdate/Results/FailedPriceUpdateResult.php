<?php

declare(strict_types=1);

namespace App\Application\Shopwired\PricingUpdate\Results;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\TransientApiFailure;

final readonly class FailedPriceUpdateResult
{
    public function __construct(
        public ?Sku $sku,
        public string $error,
        public ?TransientApiFailure $transientCause = null,
    ) {}
}
