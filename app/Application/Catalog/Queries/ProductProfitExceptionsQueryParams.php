<?php

declare(strict_types=1);

namespace App\Application\Catalog\Queries;

use App\Application\Catalog\Enums\ProductProfitReportPaymentType;
use App\Application\QuickBooks\OrderSync\Resolvers\OrderSyncCalendarResolver;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;
use App\Domain\ValueObjects\DateRange;
use DateTimeImmutable;

final readonly class ProductProfitExceptionsQueryParams
{
    /**
     * @param list<string> $skus
     */
    public function __construct(
        public DateRange $placedOnLondonDaysInclusive,
        public PageRequest $pagination,
        public ProductProfitReportPaymentType $paymentType = ProductProfitReportPaymentType::All,
        public array $skus = [],
    ) {}

    /**
     * @return array{DateTimeImmutable, DateTimeImmutable}
     */
    public function placedAtHalfOpenBounds(): array
    {
        return OrderSyncCalendarResolver::rangeBounds($this->placedOnLondonDaysInclusive->from, $this->placedOnLondonDaysInclusive->to);
    }
}
