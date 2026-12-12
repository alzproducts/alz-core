<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Resources;

use App\Application\Catalog\UseCases\GetBrandResult;
use App\Domain\Catalog\Brand\Enums\BrandInclude;
use App\Domain\Catalog\CustomFields\Enums\FieldAccess;
use App\Presentation\Http\Api\Support\RequestCallerMapper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin GetBrandResult
 */
final class BrandDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        /** @var GetBrandResult $result */
        $result = $this->resource;
        $brand = $result->brand;

        $data = BrandResource::baseFields($brand);

        if ($result->hasInclude(BrandInclude::Description)) {
            $data['description'] = $brand->description;
            if (! $result->description2AdminOnly || RequestCallerMapper::fieldAccess($request) === FieldAccess::Unrestricted) {
                $data['description2'] = $brand->description2;
            }
        }

        if ($result->hasInclude(BrandInclude::CustomFields) && $brand->customFields !== null) {
            $data['custom_fields'] = CustomFieldValueResource::collection(
                $brand->customFields->visibleTo(RequestCallerMapper::fieldAccess($request))->toList(),
            )->resolve($request);
        }

        return $data;
    }
}
