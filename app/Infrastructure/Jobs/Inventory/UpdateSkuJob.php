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
use DateTimeImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Throwable;

final class UpdateSkuJob extends AbstractJob implements ShouldBeUnique
{
    public const string LINNWORKS_NEW_ITEM_NUMBER_LOCK = 'linnworks-new-item-number';

    public int $tries = 3;

    public int $maxExceptions = 3;

    public int $uniqueFor = 300;

    public int $timeout = 110;
    /**
     * @var array<int>
     */
    public array $backoff = [30, 120, 300];

    public function uniqueId(): string
    {
        return self::LINNWORKS_NEW_ITEM_NUMBER_LOCK;
    }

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
