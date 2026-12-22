<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\Traits;

use App\Application\Catalog\Enums\ProductProfitReportPaymentType;
use App\Domain\Exceptions\ValidationFailedException;
use App\Domain\ValueObjects\DateRange;
use BackedEnum;
use Carbon\CarbonImmutable;
use Override;

/**
 * The placed-date, payment type and SKU filters every product profit endpoint takes.
 *
 * @property-read string $from
 * @property-read string $to
 */
trait FiltersProductProfitSalesTrait
{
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
    private static function saleFilterRules(): array
    {
        return [
            'payment_type' => ['nullable', 'string', 'in:' . self::values(ProductProfitReportPaymentType::cases())],
            'skus' => ['sometimes', 'array', 'max:1000'],
            'skus.*' => ['string', 'max:100'],
        ];
    }

    /**
     * intentional: refused here, as `DateRange` asserts the order and its assertion is a 500.
     *
     * @throws ValidationFailedException when `to` is before `from`
     */
    private function placedOnLondonDaysInclusive(): DateRange
    {
        $from = CarbonImmutable::parse($this->from)->toDateTimeImmutable();
        $to = CarbonImmutable::parse($this->to)->toDateTimeImmutable();
        if ($to < $from) {
            $reason = 'The to date must not be before the from date.';

            throw new ValidationFailedException('The date range is outside the allowed limits.', ['to' => [$reason]]);
        }

        return new DateRange($from, $to);
    }

    /**
     * @param list<BackedEnum> $cases
     */
    private static function values(array $cases): string
    {
        return \implode(',', \array_map(static fn(BackedEnum $case): string => (string) $case->value, $cases));
    }
}
