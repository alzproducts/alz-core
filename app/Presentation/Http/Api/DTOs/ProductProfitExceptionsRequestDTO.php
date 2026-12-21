<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\DTOs;

use App\Application\Catalog\Enums\ProductProfitReportPaymentType;
use App\Application\Catalog\Queries\ProductProfitExceptionsQueryParams;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;
use App\Presentation\Http\Api\Traits\FiltersProductProfitSalesTrait;
use Override;
use Spatie\LaravelData\Attributes\Validation\DateFormat;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Support\Validation\ValidationContext;

final class ProductProfitExceptionsRequestDTO extends Data
{
    use FiltersProductProfitSalesTrait;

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
        public readonly array $skus = [],
        #[IntegerType, Min(1), Max(1000)]
        public readonly int $per_page = 500,
        #[IntegerType, Min(1)]
        public readonly int $page = 1,
    ) {}

    /**
     * Lets `payment_type` be sent in any case, so the orders' own `ACCOUNT` and `CHECKOUT` work as filters.
     *
     * @param array<array-key, mixed> $properties
     *
     * @return array<array-key, mixed>
     */
    #[Override]
    public static function prepareForPipeline(array $properties): array
    {
        $paymentType = $properties['payment_type'] ?? null;

        return \is_string($paymentType)
            ? [...$properties, 'payment_type' => \mb_strtolower($paymentType)]
            : $properties;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(ValidationContext $context): array
    {
        return self::saleFilterRules();
    }

    /**
     * @throws ValidationFailedException when `to` is before `from`
     */
    public function toQuery(): ProductProfitExceptionsQueryParams
    {
        return new ProductProfitExceptionsQueryParams(
            placedOnLondonDaysInclusive: $this->placedOnLondonDaysInclusive(),
            pagination: PageRequest::from(page: $this->page, perPage: $this->per_page),
            paymentType: ProductProfitReportPaymentType::tryFrom($this->payment_type ?? '') ?? ProductProfitReportPaymentType::All,
            skus: \array_values(\array_unique($this->skus)),
        );
    }
}
