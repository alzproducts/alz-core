<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Feeds;

use App\Application\Feeds\ProcessProductSearchFeedUseCase;
use App\Domain\Exceptions\Data\MalformedFeedDataException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use DateTimeImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use RuntimeException;

final class ProcessProductSearchFeedJob extends AbstractJob implements ShouldBeUnique
{
    public int $tries = 6;

    public int $maxExceptions = 3;
    /**
     * @var list<int>
     */
    public array $backoff = [60, 300, 3600];

    public int $timeout = 600;

    public int $uniqueFor = 900;

    public function uniqueId(): string
    {
        return 'process-product-search-feed';
    }

    public function __construct()
    {
        $this->onQueue(QueueName::Low->value);
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [...parent::middleware(), new HandleApiExceptions()];
    }

    public function retryUntil(): DateTimeImmutable
    {
        return \now()->addHours(24)->toDateTimeImmutable();
    }

    /**
     * @throws StorageOperationFailedException
     * @throws RuntimeException
     */
    public function handle(ProcessProductSearchFeedUseCase $useCase): void
    {
        try {
            $useCase->execute();
        } catch (MalformedFeedDataException $e) {
            $this->fail($e);
        }
    }
}
