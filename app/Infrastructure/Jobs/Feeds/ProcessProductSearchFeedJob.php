<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Feeds;

use App\Application\Feeds\ProcessProductSearchFeedUseCase;
use App\Domain\Exceptions\Data\MalformedFeedDataException;
use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use RuntimeException;

final class ProcessProductSearchFeedJob extends AbstractJob implements ShouldBeUnique
{
    public int $timeout = 600;

    public int $uniqueFor = 900;

    public function uniqueId(): string
    {
        return 'process-product-search-feed';
    }

    public function __construct()
    {
        parent::__construct();
        $this->onQueue(QueueName::Low->value);
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Import;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        return [];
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

    /** @return list<object> */
    protected function innerMiddleware(): array
    {
        return [
            // intentional: calls Doofinder, which has no breaker to name in vendors().
            new HandleApiExceptions(),
        ];
    }
}
