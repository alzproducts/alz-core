<?php

declare(strict_types=1);

namespace App\Domain\RuleFixture\ValueObjects;

use JsonSerializable;

final readonly class Quantity
{
    private function __construct(public int $value) {}

    public static function fromInt(int $value): self
    {
        return new self($value);
    }
}

final readonly class Price implements JsonSerializable // error
{
    public function __construct(public int $pence) {}

    public function jsonSerialize(): int // error
    {
        return $this->pence;
    }

    public function toJson(): string // error
    {
        return (string) $this->pence;
    }
}

final readonly class Code
{
    public function __construct(public string $value) {}

    public static function fromTrusted(string $value): self // error
    {
        return new self($value);
    }

    public static function unchecked(string $value): self // error
    {
        return new self($value);
    }
}
