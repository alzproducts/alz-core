<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Resources;

use App\Application\Catalog\Results\ProductProfitByProductRowDTO;
use App\Presentation\Http\Api\Traits\FormatsProductProfitFiguresTrait;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin ProductProfitByProductRowDTO
 */
final class ProductProfitByProductRowResource extends JsonResource
{
    use FormatsProductProfitFiguresTrait;

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        /** @var ProductProfitByProductRowDTO $row */
        $row = $this->resource;

        return [
            'shopwired_product_id' => $row->shopwiredProductId,
            'title' => $row->title,
            'sku_count' => $row->skuCount,
            ...self::figures($row->figures),
        ];
    }
}
