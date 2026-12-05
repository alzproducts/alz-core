<?php

declare(strict_types=1);

namespace App\Domain\Linnworks\ValueObjects;

use App\Domain\ValueObjects\IntId;
use Random\RandomException;
use Webmozart\Assert\Assert;

final readonly class PurchaseOrderReference
{
    private function __construct(
        public string $value,
    ) {
        Assert::stringNotEmpty($value, 'Purchase order reference must not be empty');
    }

    /**
     * @throws RandomException
     */
    public static function generate(): self
    {
        return new self('PO' . \mb_str_pad((string) \random_int(0, 9_999_999_999), 10, '0', STR_PAD_LEFT));
    }

    /**
     * @throws RandomException
     */
    public static function forDropship(IntId $orderId): self
    {
        return new self('PO' . \random_int(10_000, 99_999) . '-' . $orderId->value);
    }

    public static function fromString(string $value): self
    {
        return new self($value);
    }
}
