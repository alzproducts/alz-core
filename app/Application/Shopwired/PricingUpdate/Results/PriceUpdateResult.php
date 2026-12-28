<?php

declare(strict_types=1);

namespace App\Application\Shopwired\PricingUpdate\Results;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\TransientApiFailure;

final class PriceUpdateResult
{
    public int $succeeded { get => \count($this->succeededSkus); }

    /**
     * @param list<Sku> $succeededSkus
     * @param list<SkippedPriceUpdateResult> $skipped
     * @param list<FailedPriceUpdateResult> $permanentFailures
     * @param list<FailedPriceUpdateResult> $temporaryFailures
     */
    public function __construct(
        public readonly int $total,
        /** @var list<Sku> */
        public readonly array $succeededSkus = [],
        /** @var list<SkippedPriceUpdateResult> */
        public readonly array $skipped = [],
        /** @var list<FailedPriceUpdateResult> */
        public readonly array $permanentFailures = [],
        /** @var list<FailedPriceUpdateResult> */
        public readonly array $temporaryFailures = [],
    ) {}

    public static function fromPhases(
        int $total,
        PreFlightValidationResult $preFlight,
        ?BatchApiResult $apiResult,
    ): self {
        if ($apiResult === null) {
            return new self(
                total: $total,
                skipped: $preFlight->skipped,
                permanentFailures: $preFlight->permanentFailures,
            );
        }

        return new self(
            total: $total,
            succeededSkus: $apiResult->updatedSkus,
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

    /**
     * @return TransientApiFailure|null why a retry is worth it, preferring a failure of ShopWired's own to a refusal by our limiter
     */
    public function retryCause(): ?TransientApiFailure
    {
        $retryCause = null;

        foreach ($this->temporaryFailures as $failure) {
            $cause = $failure->transientCause;

            if ($cause instanceof ExternalServiceUnavailableException && $cause->refusedByOwnLimiter) {
                $retryCause ??= $cause;
            } elseif ($cause !== null) {
                return $cause;
            }
        }

        return $retryCause;
    }

    public function allSucceeded(): bool
    {
        return ! $this->hasFailures() && $this->succeeded === $this->total;
    }

    public function isPartialSuccess(): bool
    {
        return $this->succeeded > 0 && $this->hasFailures();
    }

    public function saved(Sku $sku): bool
    {
        return \array_any($this->succeededSkus, static fn(Sku $succeeded): bool => $succeeded->value === $sku->value);
    }

    /**
     * True when the SKU was saved, or skipped because it already had the submitted price.
     */
    public function settled(Sku $sku): bool
    {
        return $this->saved($sku)
            || \array_any($this->skipped, static fn(SkippedPriceUpdateResult $skip): bool => $skip->sku->value === $sku->value);
    }

    /**
     * @param list<Sku> $succeededSkus SKUs whose every part was saved
     */
    public static function merge(int $total, array $succeededSkus, ?self $a, ?self $b): self
    {
        return new self(
            total: $total,
            succeededSkus: $succeededSkus,
            skipped: [...$a->skipped ?? [], ...$b->skipped ?? []],
            permanentFailures: [...$a->permanentFailures ?? [], ...$b->permanentFailures ?? []],
            temporaryFailures: [...$a->temporaryFailures ?? [], ...$b->temporaryFailures ?? []],
        );
    }
}
