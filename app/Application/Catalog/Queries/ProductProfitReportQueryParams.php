<?php

declare(strict_types=1);

namespace App\Application\Catalog\Queries;

use App\Application\Catalog\Enums\ProductProfitReportPaymentType;
use App\Application\Catalog\Enums\ProductProfitReportSortField;
use App\Application\Conversion\Enums\AdPlatform;
use App\Application\QuickBooks\OrderSync\Resolvers\OrderSyncCalendarResolver;
use App\Domain\Shared\Pagination\Enums\SortDirection;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;
use App\Domain\ValueObjects\DateRange;
use DateTimeImmutable;

final readonly class ProductProfitReportQueryParams
{
    /**
     * @param list<string> $skus
     * @param list<AdPlatform> $adPlatforms ad spend counted; empty counts every platform's
     * @param list<int> $adCampaignIds ad spend counted; empty counts every campaign's
     */
    public function __construct(
        public DateRange $placedOnLondonDaysInclusive,
        public PageRequest $pagination,
        public ProductProfitReportPaymentType $paymentType = ProductProfitReportPaymentType::All,
        public bool $includeAbsorbedDeliveryEstimate = true,
        public array $skus = [],
        public ProductProfitReportSortField $sortField = ProductProfitReportSortField::Profit,
        public SortDirection $sortDirection = SortDirection::Desc,
        public array $adPlatforms = [],
        public array $adCampaignIds = [],
    ) {}

    /**
     * @return array{DateTimeImmutable, DateTimeImmutable}
     */
    public function placedAtHalfOpenBounds(): array
    {
        return OrderSyncCalendarResolver::rangeBounds($this->placedOnLondonDaysInclusive->from, $this->placedOnLondonDaysInclusive->to);
    }
}
