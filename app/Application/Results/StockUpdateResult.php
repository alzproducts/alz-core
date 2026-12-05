<?php

declare(strict_types=1);

namespace App\Application\Results;

use App\Domain\Exceptions\Api\AbstractApiException;
use App\Domain\Inventory\ValueObjects\ItemStockLevel;

final readonly class StockUpdateResult
{
    /**
     * @param list<ItemStockLevel> $pushed
     * @param list<AbstractApiException> $transportFailures
     */
    public function __construct(
        public array $pushed,
        public array $transportFailures = [],
    ) {}

    public static function empty(): self
    {
        return new self(pushed: []);
    }
}
