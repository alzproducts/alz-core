<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Order\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class OrderAnalyticsHash
{
    private const int HASH_LENGTH = 64;

    public function __construct(
        public string $value,
    ) {
        Assert::length($value, self::HASH_LENGTH, 'Order analytics hash must be 64 characters (SHA-256)');
        Assert::regex($value, '/^[a-f0-9]+$/', 'Order analytics hash must be lowercase hex');
    }

    public static function fromReference(int $reference, string $salt): self
    {
        Assert::greaterThan($reference, 0, 'Order reference must be positive');
        Assert::notEmpty($salt, 'Analytics salt cannot be empty');

        return new self(\hash('sha256', $reference . $salt));
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
