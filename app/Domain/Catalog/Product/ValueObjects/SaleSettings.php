<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Domain\Catalog\Product\Enums\SaleRemovalReason;
use DateTimeImmutable;
use DateTimeInterface;

final readonly class SaleSettings
{
    public function __construct(
        public string $saleReason,
        public ?string $saleComments = null,
        public ?DateTimeImmutable $saleStartDate = null,
        public ?DateTimeImmutable $saleEndDate = null,
        public ?int $saleEndsStock = null,
        public ?SaleRemovalReason $removalReason = null,
    ) {}

    public static function forRemoval(SaleRemovalReason $reason): self
    {
        return new self(
            saleReason: $reason->label(),
            removalReason: $reason,
        );
    }

    public static function fromTypedCustomFields(CustomFieldValueList $typedCustomFields): ?self
    {
        $reason = $typedCustomFields->stringByName(SaleCustomField::Reason->value);

        return $reason === null ? null : self::fromTypedWithReason($reason, $typedCustomFields);
    }

    public static function fromTypedCustomFieldsOrReason(CustomFieldValueList $typedCustomFields, string $reasonIfUnset): self
    {
        return self::fromTypedWithReason(
            $typedCustomFields->stringByName(SaleCustomField::Reason->value) ?? $reasonIfUnset,
            $typedCustomFields,
        );
    }

    private static function fromTypedWithReason(string $reason, CustomFieldValueList $typedCustomFields): self
    {
        return new self(
            saleReason: $reason,
            saleComments: $typedCustomFields->stringByName(SaleCustomField::Comments->value),
            saleStartDate: $typedCustomFields->dateTimeByName(SaleCustomField::DateStart->value),
            saleEndDate: $typedCustomFields->dateTimeByName(SaleCustomField::DateEnd->value),
            saleEndsStock: self::parseEndsStock($typedCustomFields->stringByName(SaleCustomField::EndsStock->value)),
        );
    }

    /**
     * @param array<string, mixed> $rawCustomFields
     */
    public static function fromRawCustomFields(array $rawCustomFields): ?self
    {
        $reason = self::nonEmptyString($rawCustomFields[SaleCustomField::Reason->value] ?? null);
        if ($reason === null) {
            return null;
        }

        return new self(
            saleReason: $reason,
            saleComments: self::nonEmptyString($rawCustomFields[SaleCustomField::Comments->value] ?? null),
            saleStartDate: self::parseDateField($rawCustomFields[SaleCustomField::DateStart->value] ?? null),
            saleEndDate: self::parseDateField($rawCustomFields[SaleCustomField::DateEnd->value] ?? null),
            saleEndsStock: self::parseEndsStock(self::nonEmptyString($rawCustomFields[SaleCustomField::EndsStock->value] ?? null)),
        );
    }

    private static function nonEmptyString(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }

    private static function parseEndsStock(?string $value): ?int
    {
        return $value !== null && \is_numeric($value) ? (int) $value : null;
    }

    private static function parseDateField(mixed $value): ?DateTimeImmutable
    {
        $value = self::nonEmptyString($value);
        if ($value === null) {
            return null;
        }

        $parsed = \date_create_immutable($value);

        return $parsed !== false ? $parsed : null;
    }

    /**
     * @return array<string, string>
     */
    public static function toCustomFieldsArray(?self $settings, DateTimeImmutable $addedToSaleOn): array
    {
        return [
            SaleCustomField::DateStart->value => ($settings->saleStartDate ?? $addedToSaleOn)->format('Y-m-d'),
            SaleCustomField::Reason->value => $settings !== null ? $settings->saleReason : '',
            SaleCustomField::Comments->value => $settings !== null ? ($settings->saleComments ?? '') : '',
            SaleCustomField::DateEnd->value => $settings?->saleEndDate?->format('Y-m-d') ?? '',
            SaleCustomField::EndsStock->value => $settings?->saleEndsStock !== null
                ? (string) $settings->saleEndsStock
                : '',
        ];
    }

    /**
     * @return array{sale_reason: string, sale_comments: string|null, sale_start_date: string|null, sale_end_date: string|null, sale_ends_stock: int|null, removal_reason: string|null}
     */
    public function toArray(): array
    {
        return [
            'sale_reason' => $this->saleReason,
            'sale_comments' => $this->saleComments,
            'sale_start_date' => $this->saleStartDate?->format(DateTimeInterface::ATOM),
            'sale_end_date' => $this->saleEndDate?->format(DateTimeInterface::ATOM),
            'sale_ends_stock' => $this->saleEndsStock,
            'removal_reason' => $this->removalReason?->value,
        ];
    }
}
