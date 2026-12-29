<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Queries\ProductList;

use App\Application\Catalog\Queries\ProductListQueryParams;
use App\Domain\Catalog\Product\Enums\ProductFilterField;
use App\Domain\Catalog\Product\Enums\ProductSortField;
use App\Domain\Shared\Pagination\Enums\SortDirection;
use App\Infrastructure\Catalog\Product\Mappers\ProductSortFieldMapper;
use Illuminate\Database\Query\Builder;

final class ProductListScope
{
    public const string TITLE_SEARCH_VECTOR = "to_tsvector('english', title)";

    private const string SEARCH_QUERY = "websearch_to_tsquery('english', ?)";

    public static function apply(Builder $q, ProductListQueryParams $query): void
    {
        foreach ($query->filters as $field => $value) {
            self::applyFilter($q, ProductFilterField::tryFrom($field), $value);
        }

        $searchFilter = $query->filters[ProductFilterField::Search->value] ?? null;

        self::applyOrdering($q, $query, \is_string($searchFilter) ? $searchFilter : null);
    }

    private static function applyFilter(Builder $q, ProductFilterField $filter, mixed $value): void
    {
        $_ = match ($filter) {
            ProductFilterField::IsActive => $q->where('is_active', $value),
            ProductFilterField::CategoryId => $q->whereJsonContains('category_ids', $value),
            ProductFilterField::IsOnSale => $q->where('is_on_sale', $value),
            ProductFilterField::HasAnySale => $q->where('has_any_sale', $value),
            ProductFilterField::Sku => $q->where('sku', $value),
            ProductFilterField::HasFreeDelivery => $q->where('has_free_delivery', $value),
            ProductFilterField::Search => $q->whereRaw(
                self::TITLE_SEARCH_VECTOR . ' @@ ' . self::SEARCH_QUERY,
                [$value],
            ),
        };
    }

    private static function applyOrdering(Builder $q, ProductListQueryParams $query, ?string $searchTerm): void
    {
        if ($query->sortField !== null) {
            self::applySortField($q, $query->sortField, $query->sortDirection);
            $q->orderBy('id');
        } elseif ($searchTerm !== null) {
            $q->orderByRaw(
                'ts_rank(' . self::TITLE_SEARCH_VECTOR . ', ' . self::SEARCH_QUERY . ') DESC',
                [$searchTerm],
            )->orderBy('title')->orderBy('id');
        } else {
            $q->orderBy('id');
        }
    }

    private static function applySortField(Builder $q, ProductSortField $sortField, SortDirection $sortDirection): void
    {
        $column = ProductSortFieldMapper::toColumn($sortField);
        $direction = $sortDirection->value;

        if ($sortField === ProductSortField::ProfitMargin) {
            $q->orderByRaw("{$column} {$direction} NULLS LAST");
        } else {
            $q->orderBy($column, $direction);
        }
    }
}
