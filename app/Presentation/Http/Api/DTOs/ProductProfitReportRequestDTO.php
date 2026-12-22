<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\DTOs;

use App\Application\Catalog\Enums\ProductProfitReportPaymentType;
use App\Application\Catalog\Enums\ProductProfitReportSortField;
use App\Application\Catalog\Queries\ProductProfitReportQueryParams;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\Shared\Pagination\Enums\SortDirection;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;
use App\Presentation\Http\Api\Traits\FiltersProductProfitSalesTrait;
use Spatie\LaravelData\Attributes\Validation\DateFormat;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Support\Validation\ValidationContext;

final class ProductProfitReportRequestDTO extends Data
{
    use FiltersProductProfitSalesTrait;

    private const array TRUE_VALUES = ['1', 'true'];

    /** Keeps `(page - 1) * per_page` inside PostgreSQL's bigint OFFSET; far past the last page of any real report. */
    private const int MAX_PAGE = 1_000_000;

    /**
     * @param list<string> $skus
     */
    public function __construct(
        #[DateFormat('Y-m-d')]
        public readonly string $from,
        #[DateFormat('Y-m-d')]
        public readonly string $to,
        #[Nullable, StringType]
        public readonly ?string $payment_type = null,
        #[Nullable, StringType]
        public readonly ?string $include_absorbed_delivery_estimate = null,
        public readonly array $skus = [],
        #[IntegerType, Min(1), Max(1000)]
        public readonly int $per_page = 500,
        #[IntegerType, Min(1), Max(self::MAX_PAGE)]
        public readonly int $page = 1,
        #[Nullable, StringType]
        public readonly ?string $sort_by = null,
        #[Nullable, StringType]
        public readonly ?string $sort_direction = null,
    ) {}

    /**
     * intentional: `true` and `false` are accepted as well as `1` and `0`, unlike the other list endpoints.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(ValidationContext $context): array
    {
        return [
            ...self::saleFilterRules(),
            'include_absorbed_delivery_estimate' => ['nullable', 'string', 'in:1,0,true,false'],
            'sort_by' => ['nullable', 'string', 'in:' . self::values(ProductProfitReportSortField::cases())],
            'sort_direction' => ['nullable', 'string', 'in:' . self::values(SortDirection::cases())],
        ];
    }

    /**
     * @throws ValidationFailedException when `to` is before `from`
     */
    public function toQuery(): ProductProfitReportQueryParams
    {
        return new ProductProfitReportQueryParams(
            placedOnLondonDaysInclusive: $this->placedOnLondonDaysInclusive(),
            pagination: PageRequest::from(page: $this->page, perPage: $this->per_page),
            paymentType: ProductProfitReportPaymentType::tryFrom($this->payment_type ?? '') ?? ProductProfitReportPaymentType::All,
            includeAbsorbedDeliveryEstimate: $this->include_absorbed_delivery_estimate === null
                || \in_array($this->include_absorbed_delivery_estimate, self::TRUE_VALUES, true),
            skus: \array_values(\array_unique($this->skus)),
            sortField: ProductProfitReportSortField::tryFrom($this->sort_by ?? '') ?? ProductProfitReportSortField::Profit,
            sortDirection: SortDirection::tryFrom($this->sort_direction ?? '') ?? SortDirection::Desc,
        );
    }
}
