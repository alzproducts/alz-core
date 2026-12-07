<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\AdSpend;

use App\Application\AdSpend\UseCases\SyncAdProductDailySpendUseCase;
use App\Application\Conversion\Enums\AdPlatform;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\DateRange;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use DateTimeImmutable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

final class SyncAdProductDailySpendJob extends AbstractJob
{
    public int $tries = 6;

    public int $maxExceptions = 3;

    /**
     * @var array<int>
     */
    public array $backoff = [60, 300, 3600];

    public int $timeout = 600;

    private const int OVERLAP_RELEASE_SECONDS = 60;

    // A worker killed on timeout never releases its lock, so the lock must expire by itself.
    private const int OVERLAP_LOCK_SECONDS = 660;

    public function __construct(
        public readonly AdPlatform $platform,
        public readonly DateTimeImmutable $from,
        public readonly DateTimeImmutable $to,
    ) {
        $this->onQueue(QueueName::Low->value);
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            ...parent::middleware(),
            // One job per platform at a time: concurrent ranges share the platform's rate limit and time out.
            new WithoutOverlapping("ad-product-daily-spend-{$this->platform->value}", self::OVERLAP_RELEASE_SECONDS, self::OVERLAP_LOCK_SECONDS),
            match ($this->platform) {
                AdPlatform::Google => ServiceCircuitBreaker::googleAds(),
                AdPlatform::Bing => ServiceCircuitBreaker::bingAdsRest(),
            },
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
    public function handle(SyncAdProductDailySpendUseCase $useCase): void
    {
        $useCase->execute($this->platform, new DateRange($this->from, $this->to));
    }
}
