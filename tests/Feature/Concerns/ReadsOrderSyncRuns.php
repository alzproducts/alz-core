<?php

declare(strict_types=1);

namespace Tests\Feature\Concerns;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

trait ReadsOrderSyncRuns
{
    /**
     * @return list<array<string, mixed>> the request columns of each run this test's requests could record, oldest first
     */
    private function runRows(): array
    {
        return $this->ownRuns(DB::table('quickbooks.order_sync_runs'))
            ->orderBy('requested_at')
            ->get(['id', 'trigger', 'force_retry', 'range_from', 'range_to', 'order_references', 'status', 'candidate_count', 'finished_at'])
            ->map(static fn(object $row): array => (array) $row)
            ->values()
            ->all();
    }

    /**
     * Narrows the run table to runs matching what this test's requests carry, so a run committed by another session stays out.
     */
    abstract private function ownRuns(Builder $runs): Builder;
}
