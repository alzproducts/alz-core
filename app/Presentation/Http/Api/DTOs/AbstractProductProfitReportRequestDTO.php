<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\DTOs;

use App\Application\Catalog\Enums\ProductProfitReportPaymentType;
use App\Application\Catalog\Queries\ProductProfitReportQueryParams;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\Shared\Pagination\Enums\SortDirection;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;
use App\Presentation\Http\Api\Traits\FiltersProductProfitSalesTrait;
use BackedEnum;
use Spatie\LaravelData\Attributes\Validation\DateFormat;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Support\Validation\ValidationContext;

/**
 * The parameters both product profit reports take; only what `sort_by` accepts differs.
 */
abstract class AbstractProductProfitReportRequestDTO extends Data
{
    use FiltersProductProfitSalesTrait;

    private const array TRUE_VALUES = ['1', 'true'];

    /** Keeps `(page - 1) * per_page` inside PostgreSQL's bigint OFFSET; far past the last page of any real report. */
    private const int MAX_PAGE = 1_000_000;

    private const int MAX_AD_CAMPAIGNS = 1_000;

    /**
     * @param list<string> $skus
     * @param list<string> $ad_platforms
     * @param list<int|numeric-string> $ad_campaign_ids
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
        public readonly array $ad_platforms = [],
        public readonly array $ad_campaign_ids = [],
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
            'sort_by' => ['nullable', 'string', 'in:' . self::values(static::sortFields())],
            'sort_direction' => ['nullable', 'string', 'in:' . self::values(SortDirection::cases())],
            'ad_platforms' => ['sometimes', 'array', 'max:' . \count(AdPlatform::cases())],
            'ad_platforms.*' => ['string', 'in:' . self::values(AdPlatform::cases())],
            'ad_campaign_ids' => ['sometimes', 'array', 'max:' . self::MAX_AD_CAMPAIGNS],
            'ad_campaign_ids.*' => ['integer', 'min:1'],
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
            sortDirection: SortDirection::tryFrom($this->sort_direction ?? '') ?? SortDirection::Desc,
            adPlatforms: \array_map(AdPlatform::from(...), \array_values(\array_unique($this->ad_platforms))),
            adCampaignIds: \array_values(\array_unique(\array_map(\intval(...), $this->ad_campaign_ids))),
        );
    }

    /**
     * @return list<BackedEnum>
     */
    abstract protected static function sortFields(): array;
}
