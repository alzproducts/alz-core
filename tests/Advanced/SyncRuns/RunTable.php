<?php

declare(strict_types=1);

namespace Tests\Advanced\SyncRuns;

use App\Application\Contracts\QuickBooks\OrderSyncRunQueryRepositoryInterface;
use App\Application\QuickBooks\OrderSync\DTOs\OrderSyncRunDTO;
use App\Application\QuickBooks\OrderSync\DTOs\RequestedOrderSyncRunDTO;
use App\Application\QuickBooks\OrderSync\Enums\OrderSyncTrigger;
use App\Domain\Shared\Pagination\ValueObjects\PageRequest;
use App\Domain\ValueObjects\PaginatedList;
use LogicException;
use Override;

final class RunTable implements OrderSyncRunQueryRepositoryInterface
{
    /** @var array<string, RunRow> oldest first */
    private array $rows = [];

    /** @var array<string, string> the newest run of each trigger */
    private array $latest = [];

    public function add(RequestedOrderSyncRunDTO $run): void
    {
        $this->rows[$run->id] = new RunRow($run);
        $this->latest[$run->trigger->value] = $run->id;
    }

    public function find(?string $runId): ?RunRow
    {
        return $this->rows[$runId ?? ''] ?? null;
    }

    public function latestRow(OrderSyncTrigger $trigger): ?RunRow
    {
        return $this->find($this->latest[$trigger->value] ?? null);
    }

    #[Override]
    public function latestFor(OrderSyncTrigger $trigger): ?OrderSyncRunDTO
    {
        return $this->latestRow($trigger)?->toDomain();
    }

    #[Override]
    public function paginate(PageRequest $page): PaginatedList
    {
        throw new LogicException('Running a sync lists no runs');
    }
}
