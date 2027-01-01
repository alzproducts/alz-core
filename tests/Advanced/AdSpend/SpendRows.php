<?php

declare(strict_types=1);

namespace Tests\Advanced\AdSpend;

/**
 * Spend by date, campaign and product item, as the platform shows it or as it is stored. Costs are in millionths of the currency.
 *
 * @phpstan-type Spend array{micros: int, clicks: int, impressions: int}
 * @phpstan-type Row array{date: string, campaignId: int, item: string, spend: Spend}
 */
final readonly class SpendRows
{
    /**
     * @param array<string, Row> $rows
     */
    private function __construct(
        private array $rows = [],
    ) {}

    public static function none(): self
    {
        return new self();
    }

    public function has(string $date, int $campaignId, string $item): bool
    {
        return \array_key_exists(self::key($date, $campaignId, $item), $this->rows);
    }

    /**
     * @param Spend $spend
     */
    public function with(string $date, int $campaignId, string $item, array $spend): self
    {
        $row = ['date' => $date, 'campaignId' => $campaignId, 'item' => $item, 'spend' => $spend];

        return new self([...$this->rows, self::key($date, $campaignId, $item) => $row]);
    }

    public function without(string $date, int $campaignId, string $item): self
    {
        return new self(\array_diff_key($this->rows, [self::key($date, $campaignId, $item) => true]));
    }

    public function between(string $from, string $to): self
    {
        return new self(\array_filter($this->rows, static fn(array $row): bool => $row['date'] >= $from && $row['date'] <= $to));
    }

    public function outside(string $from, string $to): self
    {
        return new self(\array_diff_key($this->rows, $this->between($from, $to)->rows));
    }

    public function and(self $others): self
    {
        return new self([...$this->rows, ...$others->rows]);
    }

    /**
     * @return array<string, Spend> in a fixed order, so equal spend is always identical
     */
    public function toArray(): array
    {
        $spend = \array_map(static fn(array $row): array => $row['spend'], $this->rows);
        \ksort($spend);

        return $spend;
    }

    private static function key(string $date, int $campaignId, string $item): string
    {
        return "{$date}, campaign {$campaignId}, item \"{$item}\"";
    }
}
