<?php

declare(strict_types=1);

namespace Tests\Advanced\Runner;

use Webmozart\Assert\Assert;

final readonly class CommandArguments
{
    /**
     * @param list<string> $positional
     * @param array<string, string> $options
     * @param list<string> $withoutValue
     */
    private function __construct(
        public array $positional,
        private array $options,
        private array $withoutValue,
    ) {}

    /**
     * @param list<string> $arguments options as `--name=value` or `--name value`
     */
    public static function parse(array $arguments): self
    {
        $positional = [];
        $options = [];
        $withoutValue = [];
        while (($argument = \array_shift($arguments)) !== null) {
            if (! \str_starts_with($argument, '--')) {
                $positional[] = $argument;

                continue;
            }

            $parts = \explode('=', \mb_substr($argument, 2), 2);
            $name = $parts[0];
            $value = $parts[1] ?? \array_shift($arguments);
            if ($value === null || $value === '') {
                $withoutValue[] = $name;
            } else {
                $options[$name] = $value;
            }
        }

        return new self($positional, $options, $withoutValue);
    }

    public function allow(string ...$names): void
    {
        Assert::isEmpty($this->withoutValue, 'Option without a value: --' . \implode(', --', $this->withoutValue));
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
