<?php

declare(strict_types=1);

namespace App\Domain\Inventory\ValueObjects;

use App\Domain\Inventory\Enums\ExtendedPropertyName;
use Webmozart\Assert\Assert;

final readonly class ExtendedPropertyWrite
{
    private function __construct(
        public ExtendedPropertyName $name,
        public string $value,
    ) {}

    public static function create(ExtendedPropertyName $name, string $value): self
    {
        return new self($name, $value);
    }

    public static function fromString(string $name, string $value): self
    {
        $epName = ExtendedPropertyName::tryFrom($name);
        Assert::notNull($epName, "Unknown extended property name '{$name}'");

        return new self($epName, $value);
    }
}
