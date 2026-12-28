<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

enum SaleStepKind
{
    case StartSale;

    case RunQueuedJob;

    case CheckExpiredSales;

    case LetADayPass;

    case ChangeEndDate;

    case ChangeBasePrices;

    case AddShopCategory;

    case RefreshLocalCopy;

    /**
     * @return non-empty-list<Fault>
     */
    public function faults(): array
    {
        return match ($this) {
            self::StartSale, self::CheckExpiredSales, self::ChangeBasePrices => Fault::onPriceCalls(),
            self::RunQueuedJob => Fault::onJobs(),
            self::LetADayPass, self::ChangeEndDate, self::AddShopCategory, self::RefreshLocalCopy => [Fault::None],
        };
    }
}
