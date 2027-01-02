<?php

declare(strict_types=1);

namespace App\Domain\OrderRefund\ValueObjects;

use Webmozart\Assert\Assert;

final readonly class PenceAmount
{
    private const int PENCE_PER_POUND = 100;

    private function __construct(
        public int $pence,
    ) {
        Assert::greaterThanEq($pence, 0, 'A pence amount cannot be negative');
    }

    public static function fromPence(int $pence): self
    {
        return new self($pence);
    }

    public static function fromPounds(float $pounds): self
    {
        return new self((int) \round($pounds * (float) self::PENCE_PER_POUND));
    }

    public static function fromDecimal(string $pounds): self
    {
        Assert::regex($pounds, '/^\d+(\.\d+)?$/D', 'An amount must be a plain decimal');

        return self::fromPounds((float) $pounds);
    }

    public function plus(self $other): self
    {
        return new self($this->pence + $other->pence);
    }

    /**
     * Zero when the other amount is larger.
     */
    public function less(self $other): self
    {
        return new self(\max(0, $this->pence - $other->pence));
    }

    /**
     * The VAT inside this VAT-inclusive amount.
     *
     * @param int $ratePercent a whole percentage, such as 20
     */
    public function vatIncluded(int $ratePercent): self
    {
        Assert::greaterThanEq($ratePercent, 0, 'A VAT rate cannot be negative');

        return new self((int) \round($this->pence * $ratePercent / (100 + $ratePercent)));
    }

    public function isMoreThan(self $other): bool
    {
        return $this->pence > $other->pence;
    }

    public function isZero(): bool
    {
        return $this->pence === 0;
    }

    public function toDecimal(): string
    {
        return \sprintf('%d.%02d', \intdiv($this->pence, self::PENCE_PER_POUND), $this->pence % self::PENCE_PER_POUND);
    }
}
