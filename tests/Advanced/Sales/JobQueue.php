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
    public function dispatchNow(IntId $productId): void
    {
        $this->add(new QueuedJob());
    }

    #[Override]
    public function dispatchReconciliation(IntId $productId): void
    {
        $this->add(new QueuedJob());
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
