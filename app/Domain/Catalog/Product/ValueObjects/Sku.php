<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\Exceptions\Data\InvalidSkuException;

final readonly class Sku
{
    private const int MAX_LENGTH = 64;

    private function __construct(
        public string $value,
    ) {}

    /**
     * @throws InvalidSkuException
     */
    public static function fromString(string $value): self
    {
        $trimmed = \mb_trim($value);

        if ($trimmed === '') {
            throw InvalidSkuException::empty();
        }

        if (\mb_strlen($trimmed) > self::MAX_LENGTH) {
            throw InvalidSkuException::tooLong($trimmed, self::MAX_LENGTH);
        }

        return new self($trimmed);
    }

    public static function fromTrusted(string $value): self
    {
        return new self($value);
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

}
