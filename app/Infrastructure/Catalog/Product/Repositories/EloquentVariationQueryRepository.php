<?php

declare(strict_types=1);

namespace App\Infrastructure\Catalog\Product\Repositories;

use App\Application\Catalog\Queries\VariationListQueryParams;
use App\Application\Contracts\Catalog\VariationQueryRepositoryInterface;
use App\Domain\Catalog\Product\Enums\PopularityBucket;
use App\Domain\Catalog\Product\Enums\VariationFilterField;
use App\Domain\Catalog\Product\Enums\VariationSortField;
use App\Domain\Catalog\Product\ValueObjects\VariationListItem;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\PaginatedList;
use App\Infrastructure\Catalog\Product\Mappers\VariationListAssembler;
use App\Infrastructure\Catalog\Product\Mappers\VariationSortFieldMapper;
use App\Infrastructure\Catalog\Product\Models\ProductVariationViewModel;
use App\Infrastructure\Persistence\EloquentGateway;
use Closure;
use Illuminate\Database\Eloquent\Builder;

final readonly class EloquentVariationQueryRepository implements VariationQueryRepositoryInterface
{
    /** @var class-string<ProductVariationViewModel> */
    private const string VIEW_MODEL_CLASS = ProductVariationViewModel::class;

    public function __construct(
        private EloquentGateway $eloquentGateway,
        private VariationListAssembler $assembler,
    ) {}

    /**
     * {@inheritDoc}
     *
     * @return PaginatedList<VariationListItem>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function paginate(VariationListQueryParams $query): PaginatedList
    {
        return $this->eloquentGateway->paginate(
            modelClass: self::VIEW_MODEL_CLASS,
            scope: self::buildScope($query),
            relations: ['product', 'stockItem.suppliers', 'extraData'],
            mapper: fn(ProductVariationViewModel $model): VariationListItem => $this->assembler->toListItem($model, $query->includes),
            perPage: $query->pagination->perPage,
            page: $query->pagination->page,
        );
    }

    /**
     * {@inheritDoc}
     *
     * @return list<string>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function defaultSupplierNames(): array
    {
        return $this->eloquentGateway->query(
            /** @return list<string> */
            static fn(): array => \array_values(ProductVariationViewModel::query()
                ->whereNotNull('default_supplier_name')
                ->groupBy('default_supplier_name')
                ->orderByRaw('lower(default_supplier_name), default_supplier_name')
                ->pluck('default_supplier_name')
                ->filter(static fn(mixed $name): bool => \is_string($name))
                ->all()),
        );
    }

    private static function buildScope(VariationListQueryParams $query): Closure
    {
        /** @var list<array{VariationFilterField, mixed}> $resolvedFilters */
        $resolvedFilters = [];
        /** @var array{int, int}|null $popularityRange */
        $popularityRange = null;

        foreach (VariationFilterField::cases() as $field) {
            if (! \array_key_exists($field->value, $query->filters)) {
                continue;
            }

            $value = $query->filters[$field->value];

            if ($value instanceof PopularityBucket) {
                $popularityRange = $value->rankRange();

                continue;
            }

            $resolvedFilters[] = [$field, $value];
        }

        return static function (Builder $q) use ($resolvedFilters, $popularityRange, $query): void {
            self::applyFilters($q, $resolvedFilters, $popularityRange);
            self::applySorting($q, $query);
        };
    }

    /**
     * @param Builder<ProductVariationViewModel> $q
     * @param list<array{VariationFilterField, mixed}> $resolvedFilters
     * @param array{int, int}|null $popularityRange
     */
    private static function applyFilters(Builder $q, array $resolvedFilters, ?array $popularityRange): void
    {
        foreach ($resolvedFilters as [$filter, $value]) {
            $_ = match ($filter) {
                VariationFilterField::IsActive => $q->where('parent_is_active', $value),
                VariationFilterField::CategoryId => $q->whereJsonContains('parent_main_category_ids', $value),
                VariationFilterField::IsOnSale => $q->where('is_on_sale', $value),
                VariationFilterField::HasFreeDelivery => $q->where('parent_has_free_delivery', $value),
                VariationFilterField::InStock => $q->where('available_stock', $value === true ? '>' : '<=', 0),
                VariationFilterField::DefaultSupplier => $q->where('default_supplier_name', $value),
                VariationFilterField::PopularityBucket => null,
            };
        }

        if ($popularityRange !== null) {
            $q->whereBetween('popularity_rank', $popularityRange);
        }
    }

    /**
     * @param Builder<ProductVariationViewModel> $q
     */
    private static function applySorting(Builder $q, VariationListQueryParams $query): void
    {
        if ($query->sortField !== null) {
            $column = VariationSortFieldMapper::toColumn($query->sortField);
            $direction = $query->sortDirection->value;

            if ($query->sortField === VariationSortField::Popularity) {
                $q->orderByRaw("{$column} {$direction} NULLS LAST");
            } else {
                $q->orderBy($column, $direction);
            }
        }

        $q->orderBy('id');
    }
}
