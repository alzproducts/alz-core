<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

use InvalidArgumentException;
use Webmozart\Assert\Assert;

final readonly class SuiteCatalogue
{
    /**
     * @param list<PropertySuite> $properties
     * @param list<MutationSuite> $mutations
     */
    private function __construct(
        public array $properties,
        public array $mutations,
    ) {}

    public static function fromFile(string $path): self
    {
        return self::fromArray(JsonFile::read($path));
    }

    /**
     * @param array<string, mixed> $catalogue
     */
    public static function fromArray(array $catalogue): self
    {
        $rows = $catalogue['suites'] ?? null;
        Assert::isNonEmptyList($rows, 'The suite list has no suites');

        $suites = \array_map(self::suite(...), $rows);
        Assert::uniqueValues(\array_map(static fn(PropertySuite|MutationSuite $suite): string => $suite->id, $suites), 'Suite ids must be unique');

        return new self(
            \array_values(\array_filter($suites, static fn(PropertySuite|MutationSuite $suite): bool => $suite instanceof PropertySuite)),
            \array_values(\array_filter($suites, static fn(PropertySuite|MutationSuite $suite): bool => $suite instanceof MutationSuite)),
        );
    }

    /**
     * @param list<string> $ids every suite when empty
     *
     * @return non-empty-list<PropertySuite|MutationSuite> quick suites first, mutation last
     */
    public function select(array $ids): array
    {
        $all = [...$this->properties, ...$this->mutations];
        $unknown = \array_diff($ids, \array_map(static fn(PropertySuite|MutationSuite $suite): string => $suite->id, $all));
        Assert::isEmpty($unknown, 'No such suite: ' . \implode(', ', $unknown));

        $selected = $ids === [] ? $all : \array_values(\array_filter(
            $all,
            static fn(PropertySuite|MutationSuite $suite): bool => \in_array($suite->id, $ids, true),
        ));
        Assert::notEmpty($selected, 'The suite list has no suites');

        return $selected;
    }

    private static function suite(mixed $row): PropertySuite|MutationSuite
    {
        Assert::isMap($row, 'A suite is a JSON object');
        $id = self::text($row, 'id');
        $type = self::text($row, 'type');

        return match ($engine = self::text($row, 'engine')) {
            PropertySuite::ENGINE => new PropertySuite($id, $type, self::cases($row), self::files($row)),
            MutationSuite::ENGINE => new MutationSuite($id, $type, self::text($row, 'makeTarget')),
            default => throw new InvalidArgumentException("Suite {$id} has an unknown engine: {$engine}"),
        };
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function text(array $row, string $field): string
    {
        $value = $row[$field] ?? null;
        Assert::stringNotEmpty($value, "A suite needs a {$field}");

        return $value;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function cases(array $row): int
    {
        $cases = $row['cases'] ?? null;
        Assert::integer($cases, 'A property suite needs a case count');

        return $cases;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return non-empty-list<string>
     */
    private static function files(array $row): array
    {
        $files = $row['files'] ?? null;
        Assert::isNonEmptyList($files, 'A property suite needs a list of files');
        Assert::allString($files, 'A property suite\'s files are paths');

        return $files;
    }
}
