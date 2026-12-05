<?php

declare(strict_types=1);

namespace App\Application\Linnworks\Results;

use App\Application\Results\SyncResult;

/**
 * @internal
 */
final class PurchaseOrderSyncTotalsResult
{
    /** @var int<0, max> */
    private int $fetched = 0;

    /** @var int<0, max> */
    private int $saved = 0;

    /** @var list<string> */
    private array $failedReferences = [];

    /**
     * @param int<0, max> $fetched
     * @param int<0, max> $saved
     * @param list<string> $failedReferences
     */
    public static function fromBatch(int $fetched, int $saved, array $failedReferences = []): self
    {
        $result = new self();
        $result->fetched = $fetched;
        $result->saved = $saved;
        $result->failedReferences = $failedReferences;

        return $result;
    }

    public function addFetched(): void
    {
        $this->fetched++;
    }

    public function addSaved(): void
    {
        $this->saved++;
    }

    public function addFailed(string $ref): void
    {
        $this->failedReferences[] = $ref;
    }

    public function toSyncResult(): SyncResult
    {
        return new SyncResult(
            fetched: $this->fetched,
            saved: $this->saved,
            failed: \count($this->failedReferences),
            failedReferences: $this->failedReferences,
        );
    }

    /**
     * @return array{fetched: int<0, max>, saved: int<0, max>, failed: int<0, max>}
     */
    public function toLogContext(): array
    {
        return [
            'fetched' => $this->fetched,
            'saved' => $this->saved,
            'failed' => \count($this->failedReferences),
        ];
    }
}
