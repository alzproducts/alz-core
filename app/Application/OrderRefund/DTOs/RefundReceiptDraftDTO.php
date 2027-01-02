<?php

declare(strict_types=1);

namespace App\Application\OrderRefund\DTOs;

use App\Domain\OrderRefund\ValueObjects\PenceAmount;
use DateTimeImmutable;

final readonly class RefundReceiptDraftDTO
{
    /**
     * @param list<RefundReceiptLineDTO> $lines
     */
    public function __construct(
        public string $docNumber,
        public DateTimeImmutable $txnDate,
        public OriginalSaleDTO $sale,
        public array $lines,
    ) {}

    public function total(): PenceAmount
    {
        return self::sum(\array_map(static fn(RefundReceiptLineDTO $line): PenceAmount => $line->gross, $this->lines));
    }

    public function vat(): PenceAmount
    {
        return self::sum(\array_map(static fn(RefundReceiptLineDTO $line): PenceAmount => $line->vat, $this->lines));
    }

    /**
     * @param list<PenceAmount> $amounts
     */
    private static function sum(array $amounts): PenceAmount
    {
        return \array_reduce($amounts, static fn(PenceAmount $sum, PenceAmount $amount): PenceAmount => $sum->plus($amount), PenceAmount::fromPence(0));
    }
}
