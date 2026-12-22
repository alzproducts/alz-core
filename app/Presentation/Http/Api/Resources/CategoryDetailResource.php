<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Resources;

use App\Application\Catalog\UseCases\GetCategoryResult;
use App\Domain\Catalog\Category\Enums\CategoryInclude;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\ValueObjects\IntId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin GetCategoryResult
 */
final class CategoryDetailResource extends JsonResource
{
    public function __construct(
        GetCategoryResult $result,
        private readonly CustomFieldValueList $visibleCustomFields,
    ) {
        parent::__construct($result);
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        /** @var GetCategoryResult $result */
        $result = $this->resource;

        return CategoryResource::baseFields($result->category)
            + $this->conditionalIncludes($result, $request);
    }

    /**
     * @return array<string, mixed>
     */
    private function conditionalIncludes(GetCategoryResult $result, Request $request): array
    {
        $category = $result->category;
        $data = [];
        if ($result->hasInclude(CategoryInclude::Description)) {
            $data['description'] = $category->description;
        }
        if ($result->hasInclude(CategoryInclude::Description2)) {
            $data['description2'] = $category->description2;
        }
        if ($result->hasInclude(CategoryInclude::ParentIds) && $category->parentIds !== null) {
            $data['parent_ids'] = \array_map(static fn(IntId $id): int => $id->value, $category->parentIds);
        }
        if ($result->hasInclude(CategoryInclude::CustomFields) && $category->customFields !== null) {
            $data['custom_fields'] = CustomFieldValueResource::collection(
                $this->visibleCustomFields->toList(),
            )->resolve($request);
        }
        return $data;
    }
}
