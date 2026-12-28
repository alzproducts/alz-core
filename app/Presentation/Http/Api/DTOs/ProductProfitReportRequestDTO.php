<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\DTOs;

use App\Application\Catalog\Enums\ProductProfitReportSortField;
use Override;

final class ProductProfitReportRequestDTO extends AbstractProductProfitReportRequestDTO
{
    public function sortField(): ProductProfitReportSortField
    {
        return ProductProfitReportSortField::tryFrom($this->sort_by ?? '') ?? ProductProfitReportSortField::Profit;
    }

    /**
     * @return list<ProductProfitReportSortField>
     */
    #[Override]
    protected static function sortFields(): array
    {
        return ProductProfitReportSortField::cases();
    }
}
