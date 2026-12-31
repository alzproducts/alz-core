<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\ValueObjects;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use App\Domain\Catalog\CustomFields\Exceptions\InvalidCustomFieldValueException;
use App\Domain\Catalog\Product\ValueObjects\SaleSettings;
use DateTimeImmutable;
use DateTimeZone;
use Webmozart\Assert\Assert;

final readonly class DateTimeCustomFieldValue extends AbstractCustomFieldValue
{
    private const string TIMEZONE = 'Europe/London';

    /**
     * @throws InvalidCustomFieldValueException
     */
    public function __construct(
        ConfiguredFieldDefinition $definition,
        public DateTimeImmutable $value,
    ) {
        Assert::true(
            $definition->base->type->isDateType(),
            "DateTimeCustomFieldValue requires date type (Date/DateTime), got '{$definition->base->type->value}'",
        );

        parent::__construct($definition);
    }

    /**
     * @throws InvalidCustomFieldValueException
     */
    public static function fromTimestamp(ConfiguredFieldDefinition $definition, int $timestamp): self
    {
        $timezone = new DateTimeZone(self::TIMEZONE);
        $parsed = DateTimeImmutable::createFromFormat('U', (string) $timestamp);

        if ($parsed === false) {
            throw new InvalidCustomFieldValueException(
                fieldName: $definition->base->name,
                expectedType: $definition->base->type,
                actualType: 'int (invalid timestamp)',
                rawValue: $timestamp,
            );
        }

        return new self($definition, $parsed->setTimezone($timezone));
    }

    /**
     * @throws InvalidCustomFieldValueException
     */
    public static function fromDateString(ConfiguredFieldDefinition $definition, string $dateString): self
    {
        $timezone = new DateTimeZone(self::TIMEZONE);
        $parsed = \date_create_immutable($dateString, $timezone);

        if ($parsed === false) {
            throw new InvalidCustomFieldValueException(
                fieldName: $definition->base->name,
                expectedType: $definition->base->type,
                actualType: 'string (invalid date)',
                rawValue: $dateString,
            );
        }

        return new self($definition, $parsed->setTimezone($timezone));
    }

    /**
     * ShopWired keeps only the year of a date sent as text, so it must be sent a Unix timestamp.
     */
    public function toShopwiredTimestamp(): int
    {
        return $this->type() === CustomFieldType::Date
            ? SaleSettings::toShopwiredDate($this->value)
            : $this->value->getTimestamp();
    }

    public function rawValue(): DateTimeImmutable
    {
        return $this->value;
    }
}
