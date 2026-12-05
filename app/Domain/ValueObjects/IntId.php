<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class IntId
{
    private function __construct(
        public int $value,
    ) {
        Assert::positiveInteger($value, 'IntId must be a positive integer, got: %s');
    }

    public static function from(int $value): self
    {
        return new self($value);
    }

    public static function fromTrusted(int $value): self
    {
        return new self($value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
