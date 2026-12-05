<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Linnworks;

use App\Application\Linnworks\UseCases\SyncArchivedStockItemsUseCase;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use DateTimeImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class SyncArchivedStockItemsJob extends AbstractJob implements ShouldBeUnique
{
    private const int RETRY_WINDOW_SECONDS = 21600;

    public int $tries = 3;

    public int $maxExceptions = 2;
    /**
     * @var array<int>
     */
    public array $backoff = [300, 900];

    public int $timeout = 900;

    public int $uniqueFor = self::RETRY_WINDOW_SECONDS;

    public function uniqueId(): string
    {
        return 'sync-archived-stock-items';
    }

    public function __construct()
    {
        $this->onQueue(QueueName::Low->value);
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            ...parent::middleware(),
            ServiceCircuitBreaker::linnworks(),
            new HandleApiExceptions(),
        ];
    }

    public function retryUntil(): DateTimeImmutable
    {
        return \now()->addSeconds(self::RETRY_WINDOW_SECONDS)->toDateTimeImmutable();
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function handle(SyncArchivedStockItemsUseCase $useCase): void
    {
        $useCase->execute();
    }
}
