<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

use Webmozart\Assert\Assert;

/**
 * What one property left behind: {@see AbstractPropertyTestCase} writes it, the runner reads it.
 */
final readonly class PropertyResult
{
    /**
     * @param string|null $failure what failed; null when the property held
     * @param string|null $input   the smallest failing input
     */
    public function __construct(
        public string $name,
        public int $seed,
        public int $cases,
        public ?string $failure = null,
        public ?string $input = null,
    ) {}

    /**
     * @return list<self> in name order
     */
    public static function readAll(string $directory): array
    {
        $paths = \glob($directory . '/*.json');
        Assert::isArray($paths, "Cannot list {$directory}");

        return \array_map(static fn(string $path): self => self::fromArray(JsonFile::read($path)), $paths);
    }

    public function writeTo(string $directory): void
    {
        $path = $directory . '/' . \str_replace('::', '.', $this->name) . '.json';
        Assert::false(\file_exists($path), "{$this->name} already left a result: check one property per test");
        JsonFile::write($path, $this->toArray());
    }

    /**
     * @return array<string, string|int>
     */
    public function toArray(): array
    {
        return \array_filter([
            'name' => $this->name,
            'seed' => $this->seed,
            'cases' => $this->cases,
            'status' => ($this->failure === null ? SuiteStatus::Passed : SuiteStatus::Failed)->value,
            'input' => $this->input,
            'message' => $this->failure,
        ], static fn(string|int|null $value): bool => $value !== null);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function fromArray(array $row): self
    {
        $name = $row['name'] ?? null;
        $seed = $row['seed'] ?? null;
        $cases = $row['cases'] ?? null;
        $failure = $row['message'] ?? null;
        $input = $row['input'] ?? null;
        Assert::string($name);
        Assert::integer($seed);
        Assert::integer($cases);
        Assert::nullOrString($failure);
        Assert::nullOrString($input);

        return new self($name, $seed, $cases, $failure, $input);
    }
}
