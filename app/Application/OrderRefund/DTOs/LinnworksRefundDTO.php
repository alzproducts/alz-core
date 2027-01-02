<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\DTOs;

use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use App\Domain\ValueObjects\Guid;
use DateTimeImmutable;

final readonly class LinnworksRefundDTO
{
    /**
     * @param list<LinnworksRefundLineDTO> $lines
     */
    public function __construct(
        public int $id,
        public Guid $orderId,
        public DateTimeImmutable $createdAt,
        public bool $actioned,
        public ?PenceAmount $headerAmount,
        public array $lines,
    ) {}

    /**
     * @return PenceAmount|null null when the lines add up to nothing, or to something other than the refund's own amount
     */
    public function amount(): ?PenceAmount
    {
        $sum = \array_reduce(
            $this->lines,
            static fn(PenceAmount $sum, LinnworksRefundLineDTO $line): PenceAmount => $sum->plus($line->amount),
            PenceAmount::fromPence(0),
        );
        $differs = $this->headerAmount !== null && $this->headerAmount->pence !== $sum->pence;

        return $sum->isZero() || $differs ? null : $sum;
    }
}
