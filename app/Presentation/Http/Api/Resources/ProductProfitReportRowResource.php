<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Resources;

use App\Application\Catalog\Results\ProductProfitReportRowDTO;
use App\Presentation\Http\Api\Traits\FormatsProductProfitFiguresTrait;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin ProductProfitReportRowDTO
 */
final class ProductProfitReportRowResource extends JsonResource
{
    use FormatsProductProfitFiguresTrait;

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        /** @var ProductProfitReportRowDTO $row */
        $row = $this->resource;

        return [
            'sku' => $row->sku,
            'title' => $row->title,
            'shopwired_product_id' => $row->shopwiredProductId,
            ...self::figures($row->figures),
        ];
    }
}
