<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Catalog;

use App\Application\Catalog\UseCases\AuditImageHealthUseCase;
use App\Application\Catalog\UseCases\CheckImageHealthUseCase;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\AddLogContext;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use DateTimeImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class RecordProductImageHealthJob extends AbstractJob implements ShouldBeUnique
{
    /** Counts from the dispatch, so it covers the longest delay and then four hours of retries. */
    private const int RETRY_WINDOW_SECONDS = AuditImageHealthUseCase::SPREAD_SECONDS + 4 * 3600;

    public int $tries = 3;

    public int $maxExceptions = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public int $timeout = 110;

    public int $uniqueFor = self::RETRY_WINDOW_SECONDS;

    public function __construct(
        public readonly Uuid $imageId,
    ) {
        $this->onQueue(QueueName::Bulk->value);
    }

    public function uniqueId(): string
    {
        return $this->imageId->value;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            new AddLogContext(['image_id' => $this->imageId->value]),
            ...parent::middleware(),
            ServiceRateLimiter::shopwiredImageDownload(),
            new HandleApiExceptions(),
        ];
    }

    public function retryUntil(): DateTimeImmutable
    {
        return \now()->addSeconds(self::RETRY_WINDOW_SECONDS)->toDateTimeImmutable();
    }

    /**
     * @throws InvalidApiResponseException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function handle(CheckImageHealthUseCase $useCase): void
    {
        $useCase->execute($this->imageId);
    }
}
