<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class Uuid
{
    public function __construct(
        public string $value,
    ) {
        Assert::uuid($value, 'Invalid UUID format: %s');
    }

    public static function fromTrusted(string $value): self
    {
        return new self($value);
    }

    public function equals(self $other): bool
    {
        return \mb_strtolower($this->value) === \mb_strtolower($other->value);
    }
}
