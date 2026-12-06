<?php

declare(strict_types=1);

namespace App\Application\Shopwired\PricingUpdate\Results;

use App\Domain\Catalog\Product\ValueObjects\PriceUpdateItemResult;
use App\Domain\Exceptions\Api\AbstractApiException;

final readonly class PriceUpdateClientResult
{
    /**
     * @param list<PriceUpdateItemResult> $results
     * @param list<AbstractApiException> $transportFailures
     */
    public function __construct(
        public array $results,
        public array $transportFailures = [],
    ) {}
}
