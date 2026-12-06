<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

use DateInterval;
use DateTimeImmutable;
use Webmozart\Assert\Assert;

final readonly class DateRange
{
    public function __construct(
        public DateTimeImmutable $from,
        public DateTimeImmutable $to,
    ) {
        Assert::true($from <= $to, 'From date must be before or equal to to date');
    }

    public static function singleDay(DateTimeImmutable $date): self
    {
        return new self($date, $date);
    }

    /**
     * @param positive-int $days
     *
     * @return list<self>
     */
    public function chunk(int $days): array
    {
        Assert::greaterThan($days, 0, 'Chunk size must be positive');

        $step = new DateInterval("P{$days}D");
        $endOffset = new DateInterval('P' . ($days - 1) . 'D');
        $chunks = [];
        $cursor = $this->from;

        while ($cursor <= $this->to) {
            $chunks[] = new self($cursor, $this->clampToRangeEnd($cursor->add($endOffset)));
            $cursor = $cursor->add($step);
        }

        return $chunks;
    }

    private function clampToRangeEnd(DateTimeImmutable $candidate): DateTimeImmutable
    {
        return $candidate > $this->to ? $this->to : $candidate;
    }
}
