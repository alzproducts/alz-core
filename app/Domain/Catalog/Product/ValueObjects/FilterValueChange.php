<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

/**
 * Adds or removes one value in a filter slot that other people also edit, leaving the slot's other values alone.
 */
final readonly class FilterValueChange
{
    private function __construct(
        public string $value,
        public bool $isPresent,
    ) {}

    public static function add(string $value): self
    {
        return new self($value, isPresent: true);
    }

    public static function remove(string $value): self
    {
        return new self($value, isPresent: false);
    }

    /**
     * @param list<string> $slotValues
     *
     * @return list<string>
     */
    public function applyTo(array $slotValues): array
    {
        // intentional: ignores letter case, as the Offers drift view does, so an old "On sale" is replaced, not doubled.
        $siblings = \array_values(\array_filter(
            $slotValues,
            fn(string $slotValue): bool => \mb_strtolower($slotValue) !== \mb_strtolower($this->value),
        ));

        return $this->isPresent ? [...$siblings, $this->value] : $siblings;
    }
}
