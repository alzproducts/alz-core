<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Filters\ValueObjects;

final readonly class ProductFilter
{
    /**
     * @param list<string> $values
     */
    public function __construct(
        public FilterGroupDefinition $definition,
        public array $values,
    ) {}

    public function title(): string
    {
        return $this->definition->title;
    }

    public function optionNo(): int
    {
        return $this->definition->optionNo;
    }

    public function hasValues(): bool
    {
        return $this->values !== [];
    }

    public function hasValue(string $value): bool
    {
        return \in_array($value, $this->values, true);
    }

    public function firstValue(): ?string
    {
        return $this->values[0] ?? null;
    }

    /**
     * @return array{title: string, values: list<string>}
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title(),
            'values' => $this->values,
        ];
    }
}
