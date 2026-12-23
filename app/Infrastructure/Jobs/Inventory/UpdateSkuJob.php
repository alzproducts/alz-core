<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Inventory;

use App\Application\Inventory\UseCases\UpdateSkuUseCase;
use App\Domain\Exceptions\Data\InvalidSkuException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Exceptions\Inventory\SkuGenerationFailedException;
use App\Domain\Exceptions\Inventory\SkuUpdateFailedException;
use App\Domain\Inventory\Commands\UpdateSkuCommand;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use DateTimeImmutable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * SKU updates run one at a time so two jobs never take the same Linnworks auto-generated item number.
 * A job that finds the lock held is released back onto the queue, never dropped; retryUntil(), not
 * $tries, bounds how long it may keep waiting.
 */
final class UpdateSkuJob extends AbstractJob
{
    public const string LINNWORKS_NEW_ITEM_NUMBER_LOCK = 'linnworks-new-item-number';

    private const int LOCK_WAIT_RELEASE_SECONDS = 10;

    /** Outlives $timeout, so a crashed worker's lock frees itself without cutting a live job short. */
    private const int LOCK_EXPIRE_SECONDS = 120;

    public int $tries = 3;

    public int $maxExceptions = 3;

    public int $timeout = 110;
    /**
     * @var array<int>
     */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public readonly UpdateSkuCommand $command,
    ) {
        $this->onQueue(QueueName::Default->value);
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            ...parent::middleware(),
            new WithoutOverlapping(self::LINNWORKS_NEW_ITEM_NUMBER_LOCK)
                ->releaseAfter(self::LOCK_WAIT_RELEASE_SECONDS)
                ->expireAfter(self::LOCK_EXPIRE_SECONDS),
            ServiceRateLimiter::shopwiredApi(),
            ServiceCircuitBreaker::linnworks(),
            new HandleApiExceptions(),
        ];
    }

    public function retryUntil(): DateTimeImmutable
    {
        return \now()->addHours(4)->toDateTimeImmutable();
    }

    /**
     * @throws Throwable
     */
    public function handle(UpdateSkuUseCase $useCase): void
    {
        try {
            $useCase->execute($this->command);
        } catch (SkuUpdateFailedException|InvalidSkuException|SkuGenerationFailedException|DatabaseOperationFailedException|DuplicateRecordException $e) {
            $this->fail($e);
        }
    }
}
