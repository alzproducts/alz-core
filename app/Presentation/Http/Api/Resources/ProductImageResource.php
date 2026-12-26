<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Resources;

use App\Application\Catalog\Results\ProductImageResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin ProductImageResult
 */
final class ProductImageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        /** @var ProductImageResult $image */
        $image = $this->resource;

        return [
            'id' => $image->imageId->value,
            'position' => $image->position,
            'url' => $image->url,
            'alt_text' => $image->altText,
            'quality_tier' => $image->master?->qualityTier->value,
            'master_width' => $image->master?->width,
            'master_height' => $image->master?->height,
            'master_source' => $image->master?->source->value,
            'status' => $image->status->value,
            'failure_reason' => $image->failureReason,
        ];
    }
}
