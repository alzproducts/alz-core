<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\ValueObjects;

use App\Domain\Catalog\CustomFields\Enums\CustomFieldItemType;
use App\Domain\Catalog\CustomFields\Enums\CustomFieldType;
use Webmozart\Assert\Assert;

final readonly class CustomFieldDefinition
{
    /**
     * @param list<string>|null $allowedValues
     */
    public function __construct(
        public int $shopwiredId,
        public string $name,
        public CustomFieldType $type,
        public ?string $label,
        public CustomFieldItemType $itemType,
        public ?int $sortOrder,
        public ?array $allowedValues,
    ) {
        Assert::greaterThan($shopwiredId, 0, 'Custom field ID must be positive');
        Assert::notEmpty($name, 'Custom field name cannot be empty');
        Assert::maxLength($name, 40, 'Custom field name cannot exceed 40 characters');

        if ($type->requiresAllowedValues()) {
            Assert::notNull($allowedValues, 'Choice/list types require allowedValues');
            Assert::notEmpty($allowedValues, 'Choice/list types require at least one allowedValue');
        }
    }

    public function hasAllowedValues(): bool
    {
        return $this->allowedValues !== null && $this->allowedValues !== [];
    }

    public function isValueAllowed(string $value): bool
    {
        if ($this->allowedValues === null || $this->allowedValues === []) {
            return true;
        }

        return \in_array($value, $this->allowedValues, true);
    }

    public function isProductField(): bool
    {
        return $this->itemType === CustomFieldItemType::Product;
    }

    public function isCustomerField(): bool
    {
        return $this->itemType === CustomFieldItemType::Customer;
    }

    public function isOrderField(): bool
    {
        return $this->itemType === CustomFieldItemType::Order;
    }
}
