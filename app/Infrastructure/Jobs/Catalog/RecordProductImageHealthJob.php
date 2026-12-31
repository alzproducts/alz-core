<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Catalog;

use App\Application\Catalog\UseCases\AuditImageHealthUseCase;
use App\Application\Catalog\UseCases\CheckImageHealthUseCase;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Enums\RetryProfile;
use App\Infrastructure\Jobs\Enums\Vendor;
use App\Infrastructure\Jobs\Middleware\AddLogContext;
use App\Infrastructure\Jobs\Middleware\ServiceRateLimiter;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class RecordProductImageHealthJob extends AbstractJob implements ShouldBeUnique
{
    private const int RETRY_WINDOW_SECONDS = AuditImageHealthUseCase::SPREAD_SECONDS + 4 * 3600;

    public int $timeout = 110;

    public int $uniqueFor = self::RETRY_WINDOW_SECONDS;

    public function __construct(
        public readonly Uuid $imageId,
    ) {
        parent::__construct();
        $this->onQueue(QueueName::Bulk->value);
    }

    public function uniqueId(): string
    {
        return $this->imageId->value;
    }

    public function retryProfile(): RetryProfile
    {
        return RetryProfile::Import;
    }

    /** @return list<Vendor> */
    public function vendors(): array
    {
        // intentional: ShopWired's image host is not its API, so its failures must not hold the API's jobs.
        return [];
    }

    /**
     * @throws DatabaseExceptionInterface
     * @throws ExternalServiceUnavailableException
     */
    public function handle(CheckImageHealthUseCase $useCase): void
    {
        try {
            $useCase->execute($this->imageId);
        } catch (InvalidApiResponseException $e) {
            $this->fail($e);
        }
    }

    protected function retryWindowSeconds(): int
    {
        // intentional: the window counts from the dispatch, so it covers the longest delay and then four hours of retries.
        return self::RETRY_WINDOW_SECONDS;
    }

    /** @return list<object> */
    protected function outerMiddleware(): array
    {
        return [
            new AddLogContext(['image_id' => $this->imageId->value]),
        ];
    }

    /** @return list<object> */
    protected function innerMiddleware(): array
    {
        return [
            ServiceRateLimiter::shopwiredImageDownload(),
        ];
    }
}
