<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\QuickBooks;

use App\Application\QuickBooks\OrderSync\DTOs\OrderChunkRunDTO;
use App\Application\QuickBooks\OrderSync\UseCases\HandleOrderSyncRunFailureUseCase;
use App\Application\QuickBooks\OrderSync\UseCases\RunOrderChunkUseCase;
use App\Domain\Shared\ValueObjects\Deadline;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\QuickBooks\Dispatchers\QueuedOrderSyncDispatcher;
use App\Infrastructure\QuickBooks\QuickBooksOrderChunkSlot;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Runs once; waits and re-attempts are fresh copies. A redelivered payload must not run again: an
 * earlier delivery may have left a document in flight for about 120 seconds that a second run would
 * post again. Never `queue:retry` or Horizon-retry these jobs (it resets the attempt count); staff
 * re-run the range. `release()` is rejected because each release counts as an attempt.
 */
final class SyncQuickBooksOrderChunkJob extends AbstractJob
{
    public const int DEADLINE_SECONDS = 600;

    public const int WIND_DOWN_SECONDS = 300;

    public const int TIMEOUT_SECONDS = self::DEADLINE_SECONDS + self::WIND_DOWN_SECONDS;

    public int $timeout = self::TIMEOUT_SECONDS;

    public function __construct(
        public readonly OrderChunkRunDTO $run,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Low->value);
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Once;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [];
    }

    /**
     * @throws Throwable
     */
    public function handle(QuickBooksOrderChunkSlot $slot, RunOrderChunkUseCase $useCase, QueuedOrderSyncDispatcher $dispatcher): void
    {
        $ran = $slot->run(function () use ($useCase): void {
            $useCase->execute($this->run, Deadline::after(CarbonImmutable::now(), self::DEADLINE_SECONDS));
        });

        if (!$ran) {
            $dispatcher->dispatchWaiting($this->run);
        }
    }

    public function failed(Throwable $exception): void
    {
        /** @var HandleOrderSyncRunFailureUseCase $useCase */
        $useCase = \app(HandleOrderSyncRunFailureUseCase::class);
        $useCase->execute($this->run, $exception);
    }
}
