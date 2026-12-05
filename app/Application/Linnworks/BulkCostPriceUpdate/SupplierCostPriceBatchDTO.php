<?php

declare(strict_types=1);

namespace App\Application\Linnworks\BulkCostPriceUpdate;

use App\Domain\Catalog\Product\Commands\UpdateCostPriceCommand;
use Webmozart\Assert\Assert;

final readonly class SupplierCostPriceBatchDTO
{
    /**
     * @param list<UpdateCostPriceCommand> $commands
     */
    public function __construct(
        public string $supplierName,
        public array $commands,
    ) {
        Assert::notEmpty($commands, 'A supplier batch requires at least one cost price command');
    }
}
