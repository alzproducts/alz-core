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

    /**
     * Each suite is its own <id>.json, so pull requests that add suites never edit the same file.
     */
    public static function fromDirectory(string $directory): self
    {
        $files = \glob($directory . '/*.json');
        Assert::isNonEmptyList($files, "No suites in {$directory}");

        $descriptions = [];
        foreach ($files as $file) {
            $descriptions[\basename($file, '.json')] = JsonFile::read($file);
        }

        return self::fromDescriptions($descriptions);
    }

    /**
     * @param array<string, array<string, mixed>> $descriptions by suite id
     */
    public static function fromDescriptions(array $descriptions): self
    {
        $ordered = [];
        foreach ($descriptions as $id => $row) {
            $ordered[] = [self::order($id, $row), $id, self::suite($id, $row)];
        }
        \usort($ordered, static fn(array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $suites = \array_column($ordered, 2);

        return new self(
            \array_values(\array_filter($suites, static fn(PropertySuite|MutationSuite $suite): bool => $suite instanceof PropertySuite)),
            \array_values(\array_filter($suites, static fn(PropertySuite|MutationSuite $suite): bool => $suite instanceof MutationSuite)),
        );
    }

    /**
     * @param list<string> $ids every suite when empty
     *
     * @return non-empty-list<PropertySuite|MutationSuite> property suites first, mutation last, each by order and then id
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

    /**
     * @param array<string, mixed> $row
     */
    private static function order(string $id, array $row): int
    {
        $order = $row['order'] ?? null;
        Assert::integer($order, "Suite {$id} needs an order, a whole number that says when it runs");

        return $order;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function suite(string $id, array $row): PropertySuite|MutationSuite
    {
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
