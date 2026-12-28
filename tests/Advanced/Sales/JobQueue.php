<?php

declare(strict_types=1);

namespace Tests\Advanced\Sales;

use App\Application\Contracts\Shopwired\SaleReconciliationDispatcherInterface;
use App\Domain\ValueObjects\IntId;
use Override;

final class JobQueue implements SaleReconciliationDispatcherInterface
{
    /** @var list<QueuedJob> */
    private array $waiting = [];

    public private(set) bool $hasLostJob = false;

    #[Override]
    public function dispatchAddToSale(IntId $productId): void
    {
        $this->add(new QueuedJob(SaleJob::AddToSale));
    }

    #[Override]
    public function dispatchRemoveFromSale(IntId $productId): void
    {
        $this->add(new QueuedJob(SaleJob::RemoveFromSale));
    }

    #[Override]
    public function dispatchReconciliation(IntId $productId): void
    {
        // intentional: the production job is unique, so a second one is dropped while the first waits.
        if (! \array_any($this->waiting, static fn(QueuedJob $waiting): bool => $waiting->job === SaleJob::Reconcile)) {
            $this->add(new QueuedJob(SaleJob::Reconcile));
        }
    }

    public function retry(QueuedJob $failed): void
    {
        $retry = $failed->afterFailure();
        if ($retry === null) {
            $this->lose();
        } else {
            $this->add($retry);
        }
    }

    public function lose(): void
    {
        $this->hasLostJob = true;
    }

    public function forgetLostJobs(): void
    {
        $this->hasLostJob = false;
    }

    private function add(QueuedJob $job): void
    {
        $this->waiting[] = $job;
    }

    public function isEmpty(): bool
    {
        return $this->waiting === [];
    }

    /**
     * Any waiting job can come next: delays and retries put them in any order.
     */
    public function take(int $place): ?QueuedJob
    {
        if ($this->waiting === []) {
            return null;
        }

        [$job] = \array_splice($this->waiting, $place % \count($this->waiting), 1) + [null];

        return $job;
    }
}
