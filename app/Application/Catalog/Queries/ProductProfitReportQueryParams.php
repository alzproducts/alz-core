<?php

declare(strict_types=1);

namespace App\Application\Catalog\Queries;

use App\Application\Catalog\Enums\ProductProfitReportPaymentType;
use App\Application\Catalog\Enums\ProductProfitReportSortField;
use App\Application\QuickBooks\OrderSync\Resolvers\OrderSyncCalendarResolver;
use App\Domain\Shared\Pagination\Enums\SortDirection;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;
use App\Domain\ValueObjects\DateRange;
use DateTimeImmutable;

final readonly class ProductProfitReportQueryParams
{
    /**
     * @param DateRange $placedOn inclusive Europe/London calendar days of the order's placed_at
     * @param list<string> $skus empty means every SKU
     */
    public function __construct(
        public DateRange $placedOn,
        public PageRequest $pagination,
        public ProductProfitReportPaymentType $paymentType = ProductProfitReportPaymentType::All,
        public bool $includeAbsorbedDeliveryEstimate = true,
        public array $skus = [],
        public ProductProfitReportSortField $sortField = ProductProfitReportSortField::Profit,
        public SortDirection $sortDirection = SortDirection::Desc,
    ) {}

    /**
     * @return array{DateTimeImmutable, DateTimeImmutable} the half-open placed_at bounds
     */
    public function placedBounds(): array
    {
        return OrderSyncCalendarResolver::rangeBounds($this->placedOn->from, $this->placedOn->to);
    }
}
