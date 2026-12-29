<?php

declare(strict_types=1);

namespace App\Domain\Catalog\CustomFields\ValueObjects;

use Countable;
use DateTimeImmutable;
use Generator;
use IteratorAggregate;

/**
 * @implements IteratorAggregate<int, AbstractCustomFieldValue>
 */
final readonly class CustomFieldValueList implements Countable, IteratorAggregate
{
    /** @param list<AbstractCustomFieldValue> $fields */
    private function __construct(
        private array $fields,
    ) {}

    public static function empty(): self
    {
        return new self([]);
    }

    /** @param list<AbstractCustomFieldValue> $fields */
    public static function from(array $fields): self
    {
        return new self($fields);
    }

    public function findByName(string $name): ?AbstractCustomFieldValue
    {
        return \array_find(
            $this->fields,
            static fn(AbstractCustomFieldValue $field): bool => $field->name() === $name,
        );
    }

    public function stringByName(string $name): ?string
    {
        $field = $this->findByName($name);

        if (! $field instanceof StringCustomFieldValue) {
            return null;
        }

        return $field->value !== '' ? $field->value : null;
    }

    public function dateTimeByName(string $name): ?DateTimeImmutable
    {
        $field = $this->findByName($name);

        return $field instanceof DateTimeCustomFieldValue ? $field->value : null;
    }

    /**
     * @return array<string, int> each date or date-time field's name => the timestamp ShopWired stores for it
     */
    public function shopwiredTimestamps(): array
    {
        $timestamps = [];
        foreach ($this->fields as $field) {
            if ($field instanceof DateTimeCustomFieldValue) {
                $timestamps[$field->name()] = $field->toShopwiredTimestamp();
            }
        }

        return $timestamps;
    }

    /**
     * @param list<string> $names
     */
    public function withNamesOrAll(array $names): self
    {
        if ($names === []) {
            return $this;
        }

        return new self(\array_values(\array_filter(
            $this->fields,
            static fn(AbstractCustomFieldValue $field): bool => \in_array($field->name(), $names, true),
        )));
    }

    /**
     * @param list<string> $names
     */
    public function withoutNames(array $names): self
    {
        return new self(\array_values(\array_filter(
            $this->fields,
            static fn(AbstractCustomFieldValue $field): bool => ! \in_array($field->name(), $names, true),
        )));
    }

    /**
     * @return array<string, AbstractCustomFieldValue>
     */
    public function mapByName(): array
    {
        $indexed = [];
        foreach ($this->fields as $field) {
            $indexed[$field->name()] = $field;
        }

        return $indexed;
    }

    public function isEmpty(): bool
    {
        return $this->fields === [];
    }

    public function count(): int
    {
        return \count($this->fields);
    }

    /** @return Generator<int, AbstractCustomFieldValue> */
    public function getIterator(): Generator
    {
        yield from $this->fields;
    }

    /** @return list<AbstractCustomFieldValue> */
    public function toList(): array
    {
        return $this->fields;
    }
}
