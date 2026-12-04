<?php

declare(strict_types=1);

namespace App\Application\Catalog\Results;

use App\Domain\ValueObjects\PaginatedList;

final readonly class ProductProfitReportResult
{
    /**
     * @param PaginatedList<ProductProfitReportRowDTO> $rows
     */
    public function __construct(
        public PaginatedList $rows,
        public ProductProfitReportTotalsDTO $totals,
    ) {}
}
