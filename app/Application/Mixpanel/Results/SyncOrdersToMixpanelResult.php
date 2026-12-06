<?php

declare(strict_types=1);

namespace App\Application\Mixpanel\Results;

final readonly class SyncOrdersToMixpanelResult
{
    /**
     * @param int<0, max> $ordersInRange
     * @param int<0, max> $skipped
     * @param int<0, max> $synced
     * @param int<0, max> $checkoutEventsCreated
     * @param int<0, max> $productEventsCreated
     */
    public function __construct(
        public int $ordersInRange,
        public int $skipped,
        public int $synced,
        public int $checkoutEventsCreated,
        public int $productEventsCreated,
    ) {}

    public function allSkipped(): bool
    {
        return $this->ordersInRange > 0 && $this->synced === 0;
    }

    public function isEmpty(): bool
    {
        return $this->ordersInRange === 0;
    }

    public static function empty(): self
    {
        return new self(
            ordersInRange: 0,
            skipped: 0,
            synced: 0,
            checkoutEventsCreated: 0,
            productEventsCreated: 0,
        );
    }

    /**
     * @return int<0, max>
     */
    public function totalEventsCreated(): int
    {
        return $this->checkoutEventsCreated + $this->productEventsCreated;
    }
}
