<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Inventory;

use App\Application\Inventory\UseCases\SyncDeltaStockToShopwiredUseCase;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Infrastructure\LockAcquisitionException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use DateTimeImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Facades\Log;

final class SyncDeltaStockToShopwiredJob extends AbstractJob implements ShouldBeUnique
{
    private const int RETRY_DELAY_SECONDS = 30;

    public int $tries = 4;
    public int $maxExceptions = 2;

    /** @var array<int> */
    public array $backoff = [self::RETRY_DELAY_SECONDS];

    public int $timeout = 60;

    public int $uniqueFor = 300;

    public function uniqueId(): string
    {
        return 'sync-delta-stock-to-shopwired';
    }

    public function __construct()
    {
        $this->onQueue(QueueName::Default->value);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            ...parent::middleware(),
            ServiceCircuitBreaker::linnworks(),
            ServiceCircuitBreaker::shopwired(),
            new HandleApiExceptions(),
        ];
    }

    public function retryUntil(): DateTimeImmutable
    {
        return \now()->addHours(4)->toDateTimeImmutable();
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function handle(SyncDeltaStockToShopwiredUseCase $useCase): void
    {
        try {
            $useCase->execute();
        } catch (LockAcquisitionException $e) {
            // intentional: released, not rethrown, so waiting for the other stock sync never counts towards $maxExceptions
            Log::info('Stock sync lock unavailable, releasing for retry', ['job' => self::class, ...$e->context()]);
            $this->release(self::RETRY_DELAY_SECONDS);
        }
    }
}
