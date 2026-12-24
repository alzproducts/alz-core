<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

use App\Domain\Shared\Money\ValueObjects\DecimalMoney;
use App\Domain\ValueObjects\PaginatedList;

/**
 * @template TRow of ProductProfitReportRowDTO|ProductProfitByProductRowDTO
 */
final readonly class ProductProfitReportResult
{
    /**
     * @param PaginatedList<TRow> $rows
     * @param DecimalMoney|null $unattributedAdSpend spend matching no known SKU, kept out of the rows and their totals;
     *                                               null when the report is filtered by SKU
     */
    public function __construct(
        public PaginatedList $rows,
        public ProductProfitFiguresDTO $rowTotals,
        public ?DecimalMoney $unattributedAdSpend,
    ) {}
}
