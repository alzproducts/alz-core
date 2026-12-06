<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class ProductVariationOption
{
    public function __construct(
        public int $optionId,
        public string $optionName,
        public int $valueId,
        public string $valueName,
    ) {
        Assert::greaterThanEq($optionId, 0, 'Option ID cannot be negative');
        Assert::notEmpty($optionName, 'Option name cannot be empty');
        Assert::greaterThanEq($valueId, 0, 'Value ID cannot be negative');
        Assert::notEmpty($valueName, 'Value name cannot be empty');
    }

    public function toDisplayString(): string
    {
        return "{$this->optionName}: {$this->valueName}";
    }

    /**
     * @return array{option_id: int, option_name: string, value_id: int, value_name: string}
     */
    public function toArray(): array
    {
        return [
            'option_id' => $this->optionId,
            'option_name' => $this->optionName,
            'value_id' => $this->valueId,
            'value_name' => $this->valueName,
        ];
    }

    /**
     * @param array{option_id: int, option_name: string, value_id: int, value_name: string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            optionId: $data['option_id'],
            optionName: $data['option_name'],
            valueId: $data['value_id'],
            valueName: $data['value_name'],
        );
    }
}
