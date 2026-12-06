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

final class SyncAdProductDailySpendJob extends AbstractJob
{
    public int $tries = 6;

    public int $maxExceptions = 3;

    /**
     * @var array<int>
     */
    public array $backoff = [60, 300, 3600];

    public int $timeout = 600;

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
