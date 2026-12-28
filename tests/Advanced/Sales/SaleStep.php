<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

/**
 * One event in the product's life, read from one whole number so that Eris can shrink a failing case.
 */
final readonly class SaleStep
{
    public const int HIGHEST = 9_999_999;

    // intentional: repeats are weights, and the first kinds are the ones a failing case shrinks towards.
    private const array KINDS = [
        SaleStepKind::StartSale,
        SaleStepKind::RunQueuedJob,
        SaleStepKind::CheckExpiredSales,
        SaleStepKind::LetADayPass,
        SaleStepKind::StartSale,
        SaleStepKind::RunQueuedJob,
        SaleStepKind::RunQueuedJob,
        SaleStepKind::CheckExpiredSales,
        SaleStepKind::ChangeEndDate,
        SaleStepKind::ChangeBasePrices,
        SaleStepKind::AddShopCategory,
        SaleStepKind::RefreshLocalCopy,
    ];

    /** Days until the sale's last day, today being 0; null is a sale without an end date. */
    private const array DAYS_UNTIL_END = [0, 1, 2, 3, null];

    /**
     * @param non-empty-list<SaleSku> $skus
     * @param int $amount a number the step turns into a price, a category or a place in the queue
     */
    private function __construct(
        public SaleStepKind $kind,
        public array $skus,
        public int $amount,
        public ?int $daysUntilEnd,
        public Fault $fault,
        public SaleSku $refusedSku,
    ) {}

    public static function withFault(int $number): self
    {
        $kind = self::pick(self::KINDS, $number);

        return new self(
            $kind,
            self::pick(SaleSku::combinations(), $number),
            self::digit($number, 50),
            self::pick(self::DAYS_UNTIL_END, $number),
            self::pick($kind->faults(), $number),
            self::pick(SaleSku::cases(), $number),
        );
    }

    public static function withoutFault(int $number): self
    {
        $step = self::withFault($number);

        return new self($step->kind, $step->skus, $step->amount, $step->daysUntilEnd, Fault::None, $step->refusedSku);
    }

    /**
     * Whether ShopWired stores this step's price for the SKU: it does even when its reply is lost.
     */
    public function reachesBasePriceOf(SaleSku $sku): bool
    {
        return $this->fault !== Fault::PricesRefused && ! ($this->fault === Fault::OnePriceRefused && $this->refusedSku === $sku);
    }

    public function describe(): string
    {
        $skus = \implode('+', \array_column($this->skus, 'name'));
        $end = $this->daysUntilEnd === null ? 'no end date' : "ends in {$this->daysUntilEnd} days";
        $details = match ($this->kind) {
            SaleStepKind::StartSale => " {$skus} #{$this->amount}, {$end}",
            SaleStepKind::ChangeEndDate => " {$end}",
            SaleStepKind::ChangeBasePrices => " {$skus} #{$this->amount}",
            SaleStepKind::RunQueuedJob, SaleStepKind::AddShopCategory => " #{$this->amount}",
            SaleStepKind::CheckExpiredSales, SaleStepKind::LetADayPass, SaleStepKind::RefreshLocalCopy => '',
        };

        return $this->kind->name . $details . ($this->fault === Fault::None ? '' : " ({$this->fault->name}, {$this->refusedSku->name})");
    }

    /**
     * @template T
     *
     * @param non-empty-list<T> $choices
     *
     * @return T
     */
    private static function pick(array $choices, int &$number): mixed
    {
        return $choices[self::digit($number, \count($choices))] ?? $choices[0];
    }

    private static function digit(int &$number, int $base): int
    {
        $digit = $number % $base;
        $number = \intdiv($number, $base);

        return $digit;
    }
}
