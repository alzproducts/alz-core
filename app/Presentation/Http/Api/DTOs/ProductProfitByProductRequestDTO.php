<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\DTOs;

use App\Application\Catalog\Enums\ProductProfitByProductSortField;
use Override;

final class ProductProfitByProductRequestDTO extends AbstractProductProfitReportRequestDTO
{
    public function sortField(): ProductProfitByProductSortField
    {
        return ProductProfitByProductSortField::tryFrom($this->sort_by ?? '') ?? ProductProfitByProductSortField::Profit;
    }

    /**
     * @return list<ProductProfitByProductSortField>
     */
    #[Override]
    protected static function sortFields(): array
    {
        return ProductProfitByProductSortField::cases();
    }
}
