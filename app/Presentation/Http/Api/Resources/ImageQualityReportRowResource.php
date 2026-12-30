<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Resources;

use App\Application\Catalog\Results\ImageQualityReportRowDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin ImageQualityReportRowDTO
 */
final class ImageQualityReportRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        /** @var ImageQualityReportRowDTO $row */
        $row = $this->resource;

        return [
            'product_id' => $row->productId->value,
            'title' => $row->title,
            'thumbnail_url' => $row->thumbnailUrl,
            'lowest_tier' => $row->worstMaster?->qualityTier->value,
            'master_width' => $row->worstMaster?->width,
            'master_height' => $row->worstMaster?->height,
            'images_needing_work' => $row->imagesNeedingWork,
        ];
    }
}
