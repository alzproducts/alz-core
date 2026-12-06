<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Product\ValueObjects;

use App\Domain\Exceptions\Data\InvalidGtinException;

final readonly class Gtin
{
    private const array VALID_LENGTHS = [8, 12, 13, 14];

    private function __construct(
        public string $value,
    ) {}

    /**
     * @throws InvalidGtinException
     */
    public static function fromString(string $value): self
    {
        $normalized = self::normalize($value);
        self::assertDigitsAndLength($normalized, $value);

        if (!self::isValidCheckDigit($normalized)) {
            throw new InvalidGtinException($value, 'invalid check digit');
        }

        return new self($normalized);
    }

    /**
     * @throws InvalidGtinException
     */
    private static function normalize(string $value): string
    {
        $normalized = \preg_replace('/[\s\-]/', '', $value);

        if (!\is_string($normalized)) {
            throw new InvalidGtinException($value, 'normalization failed');
        }

        return $normalized;
    }

    /**
     * @throws InvalidGtinException
     */
    private static function assertDigitsAndLength(string $normalized, string $original): void
    {
        if (\preg_match('/^\d+$/', $normalized) !== 1) {
            throw new InvalidGtinException($original, 'must contain only digits');
        }

        if (!\in_array(\mb_strlen($normalized), self::VALID_LENGTHS, true)) {
            throw new InvalidGtinException(
                $original,
                \sprintf('must be %s digits, got %d', \implode('/', self::VALID_LENGTHS), \mb_strlen($normalized)),
            );
        }
    }

    public static function tryFromString(?string $value): ?self
    {
        if ($value === null || \mb_trim($value) === '') {
            return null;
        }

        $normalized = self::normalizeAndValidate($value);

        return $normalized !== null ? new self($normalized) : null;
    }

    private static function normalizeAndValidate(string $value): ?string
    {
        $normalized = \preg_replace('/[\s\-]/', '', $value);

        if (! \is_string($normalized)
            || \preg_match('/^\d+$/', $normalized) !== 1
            || ! \in_array(\mb_strlen($normalized), self::VALID_LENGTHS, true)
            || ! self::isValidCheckDigit($normalized)) {
            return null;
        }

        return $normalized;
    }

    public static function fromTrusted(string $value): self
    {
        return new self($value);
    }

    public function __toString(): string
    {
        return $this->value;
    }

    private static function isValidCheckDigit(string $gtin): bool
    {
        $length = \mb_strlen($gtin);
        $checkDigit = (int) $gtin[$length - 1];

        $sum = 0;
        $multiplier = 3;

        for ($i = $length - 2; $i >= 0; $i--) {
            $sum += (int) $gtin[$i] * $multiplier;
            $multiplier = $multiplier === 3 ? 1 : 3;
        }

        $calculatedCheck = (10 - ($sum % 10)) % 10;

        return $calculatedCheck === $checkDigit;
    }
}
