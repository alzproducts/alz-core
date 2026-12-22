<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

use Webmozart\Assert\Assert;

final readonly class CommandArguments
{
    /**
     * @param list<string> $positional
     * @param array<string, string> $options
     */
    private function __construct(
        public array $positional,
        private array $options,
    ) {}

    /**
     * @param list<string> $arguments options as `--name=value` or `--name value`
     */
    public static function parse(array $arguments): self
    {
        $positional = [];
        $options = [];
        while (($argument = \array_shift($arguments)) !== null) {
            if (! \str_starts_with($argument, '--')) {
                $positional[] = $argument;

                continue;
            }

            $parts = \explode('=', \mb_substr($argument, 2), 2);
            $name = $parts[0];
            $value = $parts[1] ?? \array_shift($arguments);
            Assert::stringNotEmpty($value, "--{$name} needs a value");
            $options[$name] = $value;
        }

        return new self($positional, $options);
    }

    public function allow(string ...$names): void
    {
        $unknown = \array_diff(\array_keys($this->options), $names);
        Assert::isEmpty($unknown, 'Unknown option: --' . \implode(', --', $unknown));
    }

    public function text(string $name): ?string
    {
        return $this->options[$name] ?? null;
    }

    public function required(string $name): string
    {
        $value = $this->text($name);
        Assert::notNull($value, "--{$name} is required");

        return $value;
    }

    public function wholeNumber(string $name): ?int
    {
        $value = $this->text($name);
        if ($value === null) {
            return null;
        }
        Assert::digits($value, "--{$name} must be a whole number");

        return (int) $value;
    }
}
