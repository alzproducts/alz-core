<?php

declare(strict_types=1);

namespace App\Application\Shopwired\PricingUpdate\Results;

final readonly class PriceUpdateResult
{
    /**
     * @param list<SkippedPriceUpdateResult> $skipped
     * @param list<FailedPriceUpdateResult> $permanentFailures
     * @param list<FailedPriceUpdateResult> $temporaryFailures
     */
    public function __construct(
        public int $total,
        public int $succeeded,
        /** @var list<SkippedPriceUpdateResult> */
        public array $skipped = [],
        /** @var list<FailedPriceUpdateResult> */
        public array $permanentFailures = [],
        /** @var list<FailedPriceUpdateResult> */
        public array $temporaryFailures = [],
    ) {}

    public static function fromPhases(
        int $total,
        PreFlightValidationResult $preFlight,
        ?BatchApiResult $apiResult,
    ): self {
        if ($apiResult === null) {
            return new self(
                total: $total,
                succeeded: 0,
                skipped: $preFlight->skipped,
                permanentFailures: $preFlight->permanentFailures,
            );
        }

        return new self(
            total: $total,
            succeeded: $apiResult->succeeded,
            skipped: $preFlight->skipped,
            permanentFailures: [
                ...$preFlight->permanentFailures,
                ...$apiResult->permanentFailures,
            ],
            temporaryFailures: $apiResult->temporaryFailures,
        );
    }

    public function hasFailures(): bool
    {
        return $this->permanentFailures !== [] || $this->temporaryFailures !== [];
    }

    public function allSucceeded(): bool
    {
        return ! $this->hasFailures() && $this->succeeded === $this->total;
    }

    public function isPartialSuccess(): bool
    {
        return $this->succeeded > 0 && $this->hasFailures();
    }

    public function withTotal(int $total): self
    {
        return new self($total, $this->succeeded, $this->skipped, $this->permanentFailures, $this->temporaryFailures);
    }

    public static function merge(?self $a, ?self $b): self
    {
        if ($a === null) {
            return $b ?? new self(total: 0, succeeded: 0);
        }
        if ($b === null) {
            return $a;
        }

        return new self(
            total: $a->total + $b->total,
            succeeded: $a->succeeded + $b->succeeded,
            skipped: [...$a->skipped, ...$b->skipped],
            permanentFailures: [...$a->permanentFailures, ...$b->permanentFailures],
            temporaryFailures: [...$a->temporaryFailures, ...$b->temporaryFailures],
        );
    }
}
