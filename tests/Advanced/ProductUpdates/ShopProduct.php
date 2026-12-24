<?php

declare(strict_types=1);

namespace Tests\Advanced\ProductUpdates;

/**
 * The filters and custom fields one product has in ShopWired, and what the rule says each change to them leaves.
 *
 * @phpstan-type Filters array<int, list<string>>
 * @phpstan-type FieldValue string|bool|list<string>|list<int>
 * @phpstan-type Fields array<int|string, FieldValue>
 * @phpstan-type FilterChange array{slot: int, kind: value-of<FilterChangeKind>, values: non-empty-list<string>}
 * @phpstan-type FieldChanges non-empty-array<int|string, FieldValue|null>
 */
final readonly class ShopProduct
{
    /**
     * @param Filters $filters slot number => values
     * @param Fields $fields name => value
     */
    public function __construct(
        public array $filters,
        public array $fields,
    ) {}

    /**
     * Adding and removing one value ignores letter case, so an old "On sale" is replaced by "On Sale".
     *
     * @param FilterChange $change
     */
    public function withFilterChange(array $change): self
    {
        $named = $change['values'][0];
        $others = \array_values(\array_filter(
            $this->filters[$change['slot']] ?? [],
            static fn(string $value): bool => \mb_strtolower($value) !== \mb_strtolower($named),
        ));
        $values = match (FilterChangeKind::from($change['kind'])) {
            FilterChangeKind::ReplaceSlot => $change['values'],
            FilterChangeKind::ClearSlot => [],
            FilterChangeKind::AddValue => [...$others, $named],
            FilterChangeKind::RemoveValue => $others,
        };

        return new self(\array_replace($this->filters, [$change['slot'] => $values]), $this->fields);
    }

    /**
     * @param FieldChanges $changes a null empties its field
     */
    public function withFieldChanges(array $changes): self
    {
        return new self($this->filters, \array_replace(
            $this->fields,
            \array_map(static fn(string|bool|array|null $value): string|bool|array => $value ?? '', $changes),
        ));
    }

    /**
     * The filters without what no document promises: the order of slots and values, and whether a slot stays once its last
     * value is removed.
     *
     * @return Filters
     */
    public function comparableFilters(): array
    {
        $filters = [];
        foreach ($this->filters as $slot => $values) {
            if ($values !== []) {
                \sort($values, SORT_STRING);
                $filters[$slot] = $values;
            }
        }
        \ksort($filters);

        return $filters;
    }

    /**
     * The custom fields without their order, and with an empty one left out, as it means the same as a missing one.
     *
     * @return Fields
     */
    public function comparableFields(): array
    {
        $fields = \array_filter($this->fields, static fn(string|bool|array $value): bool => $value !== '');
        \ksort($fields, SORT_STRING);

        return $fields;
    }
}
