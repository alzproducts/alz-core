<?php

declare(strict_types=1);

namespace Tests\Advanced\AdSpend;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;

/**
 * Stops the sync under way at the fetch window its history names.
 */
final class SyncStop
{
    /** Whether the sync under way was stopped. */
    public private(set) bool $met = false;

    private SyncFault $fault = SyncFault::None;

    private int $windowsBefore = 0;

    public function startSync(SyncFault $fault, int $windowsBefore): void
    {
        $this->fault = $fault;
        $this->windowsBefore = $windowsBefore;
        $this->met = false;
    }

    /**
     * @throws ExternalServiceUnavailableException
     */
    public function beforeFetch(): void
    {
        if ($this->stopsAt(SyncFault::FetchFails)) {
            throw new ExternalServiceUnavailableException('Ad platform');
        }
    }

    /**
     * @throws DatabaseOperationFailedException
     */
    public function beforeSave(): void
    {
        if ($this->stopsAt(SyncFault::SaveFails)) {
            throw new DatabaseOperationFailedException('replace spend', 'planned fault');
        }
    }

    public function afterSave(): void
    {
        if ($this->stopsAt(SyncFault::DiesAfterSaving)) {
            throw new WorkerDiedError('The worker died after a save');
        }

        --$this->windowsBefore;
    }

    private function stopsAt(SyncFault $fault): bool
    {
        $stops = $this->fault === $fault && $this->windowsBefore === 0;
        $this->met = $this->met || $stops;

        return $stops;
    }
}
