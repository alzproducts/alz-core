<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Resources;

use App\Application\Catalog\UseCases\GetProductResult;
use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Filters\ValueObjects\ProductFilter;
use App\Domain\Catalog\Product\Enums\ProductInclude;
use App\Domain\Catalog\Product\ValueObjects\ProductSupplier;
use App\Domain\ValueObjects\IntId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @mixin GetProductResult
 */
final class ProductDetailResource extends JsonResource
{
    public function __construct(
        GetProductResult $result,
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
        /** @var GetProductResult $result */
        $result = $this->resource;

        return ProductResource::baseFields($result->product)
            + $this->conditionalIncludes($result, $request)
            + ['meta' => $result->product->meta->toArray()];
    }

    /**
     * @return array<string, mixed>
     */
    private function conditionalIncludes(GetProductResult $result, Request $request): array
    {
        return $this->scalarIncludes($result)
            + $this->linnworksIncludes($result)
            + $this->collectionIncludes($result, $request);
    }

    /**
     * @return array<string, mixed>
     */
    private function scalarIncludes(GetProductResult $result): array
    {
        $product = $result->product;
        $data = [];
        $data['variations'] = ProductVariationResource::collection($product->variations ?? []);
        if ($result->hasInclude(ProductInclude::Description)) {
            $data['description'] = $product->description;
        }
        if ($result->hasInclude(ProductInclude::SaleSettings) && $product->saleSettings !== null) {
            $data['sale_settings'] = $product->saleSettings->toArray();
        }
        if ($result->hasInclude(ProductInclude::Suppliers) && $product->suppliers !== null) {
            $data['suppliers'] = \array_map(
                static fn(ProductSupplier $s): array => $s->toArray(),
                $product->suppliers,
            );
        }
        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function linnworksIncludes(GetProductResult $result): array
    {
        $product = $result->product;
        $data = [];
        if ($result->hasInclude(ProductInclude::Inventory) && $product->inventory !== null) {
            $data['inventory'] = $product->inventory->toArray();
        }
        if ($result->hasInclude(ProductInclude::Stock) && $product->stock !== null) {
            $data['stock'] = $product->stock->toArray();
        }
        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function collectionIncludes(GetProductResult $result, Request $request): array
    {
        $product = $result->product;
        $data = [];
        if ($result->hasInclude(ProductInclude::CategoryIds)) {
            $data['category_ids'] = \array_map(static fn(IntId $id): int => $id->value, $product->categoryIds);
        }
        if ($result->hasInclude(ProductInclude::CustomFields)) {
            $data['custom_fields'] = CustomFieldValueResource::collection(
                $this->visibleCustomFields->toList(),
            )->resolve($request);
        }
        if ($result->hasInclude(ProductInclude::Filters)) {
            $data['filters'] = \array_map(static fn(ProductFilter $filter): array => $filter->toArray(), $product->filters);
        }
        return $data;
    }
}
