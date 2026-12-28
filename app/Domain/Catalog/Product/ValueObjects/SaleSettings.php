<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\Catalog\CustomFields\ValueObjects\CustomFieldValueList;
use App\Domain\Catalog\Product\Enums\SaleCustomField;
use App\Domain\Catalog\Product\Enums\SaleRemovalReason;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

final readonly class SaleSettings
{
    /** ShopWired stores date custom fields as a Unix timestamp; a sale date is midnight on its day in this zone. */
    public const string DATE_TIMEZONE = 'Europe/London';

    /** A stored sale date before this year is a truncated value (a `Y-m-d` string ShopWired kept as its year), never a real date. */
    private const int EARLIEST_REAL_SALE_YEAR = 2000;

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
        if ($reason === null) {
            return null;
        }

        return new self(
            saleReason: $reason,
            saleComments: $typedCustomFields->stringByName(SaleCustomField::Comments->value),
            saleStartDate: self::realDate($typedCustomFields->dateTimeByName(SaleCustomField::DateStart->value)),
            saleEndDate: self::realDate($typedCustomFields->dateTimeByName(SaleCustomField::DateEnd->value)),
            saleEndsStock: self::parseEndsStock($typedCustomFields->stringByName(SaleCustomField::EndsStock->value)),
        );
    }

    /**
     * @param array<string, mixed> $rawCustomFields
     */
    public static function fromRawCustomFields(array $rawCustomFields): ?self
    {
        $reason = self::nonEmptyString($rawCustomFields[SaleCustomField::Reason->value] ?? null);

        return $reason === null ? null : self::fromRawWithReason($reason, $rawCustomFields);
    }

    /**
     * @param array<string, mixed> $rawCustomFields
     */
    public static function fromRawCustomFieldsOrReason(array $rawCustomFields, string $reasonIfUnset): self
    {
        return self::fromRawWithReason(
            self::nonEmptyString($rawCustomFields[SaleCustomField::Reason->value] ?? null) ?? $reasonIfUnset,
            $rawCustomFields,
        );
    }

    /**
     * @param array<string, mixed> $rawCustomFields
     */
    private static function fromRawWithReason(string $reason, array $rawCustomFields): self
    {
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
        $timezone = new DateTimeZone(self::DATE_TIMEZONE);

        if (\is_int($value)) {
            return self::realDate(new DateTimeImmutable('@0')->setTimezone($timezone)->setTimestamp($value));
        }

        $value = self::nonEmptyString($value);
        if ($value === null) {
            return null;
        }

        $parsed = \date_create_immutable($value, $timezone);

        return $parsed !== false ? self::realDate($parsed->setTimezone($timezone)) : null;
    }

    /**
     * The value ShopWired stores for a date custom field: the Unix timestamp of midnight, in the business time zone, on the date's calendar day.
     */
    public static function toShopwiredDate(DateTimeImmutable $date): int
    {
        return $date->setTimezone(new DateTimeZone(self::DATE_TIMEZONE))
            ->setDate((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'))
            ->setTime(0, 0)
            ->getTimestamp();
    }

    public static function realDate(?DateTimeImmutable $date): ?DateTimeImmutable
    {
        return $date !== null && ! self::isTruncatedDate($date) ? $date : null;
    }

    public static function isTruncatedDate(DateTimeImmutable $date): bool
    {
        return (int) $date->format('Y') < self::EARLIEST_REAL_SALE_YEAR;
    }

    /**
     * @return array<string, string|int>
     */
    public static function toCustomFieldsArray(self $settings, DateTimeImmutable $addedToSaleOn): array
    {
        return [
            SaleCustomField::DateStart->value => self::toShopwiredDate($settings->saleStartDate ?? $addedToSaleOn),
            SaleCustomField::Reason->value => $settings->saleReason,
            SaleCustomField::Comments->value => $settings->saleComments ?? '',
            SaleCustomField::DateEnd->value => $settings->saleEndDate !== null ? self::toShopwiredDate($settings->saleEndDate) : '',
            SaleCustomField::EndsStock->value => (string) $settings->saleEndsStock,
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
