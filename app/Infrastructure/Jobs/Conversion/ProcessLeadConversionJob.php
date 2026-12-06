<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Conversion;

use App\Application\Conversion\Enums\AdPlatform;
use App\Application\Conversion\UseCases\ProcessLeadConversionUseCase;
use App\Domain\ContactSubmission\Exceptions\ActionTypeMismatchException;
use App\Domain\Conversion\Exceptions\UnsupportedConversionTypeException;
use App\Domain\Exceptions\Data\AbstractDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use DateTimeImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class ProcessLeadConversionJob extends AbstractJob implements ShouldBeUnique
{
    public int $tries = 5;

    public int $maxExceptions = 5;

    public int $timeout = 75;

    /**
     * @var array<int>
     */
    public array $backoff = [60, 300, 3600, 43200];

    public int $uniqueFor = 300;

    public function __construct(
        public readonly string $submissionId,
        public readonly string $actionId,
        public readonly AdPlatform $platform,
    ) {
        $this->onQueue(QueueName::Default->value);
    }

    public function uniqueId(): string
    {
        return $this->submissionId . ':' . $this->platform->value;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        $circuitBreaker = match ($this->platform) {
            AdPlatform::Google => ServiceCircuitBreaker::googleAds(),
            AdPlatform::Bing => ServiceCircuitBreaker::bingAdsRest(),
        };

        // intentional: HandleApiExceptions wraps the breaker so the breaker still counts transients carrying retryAfter
        return [
            ...parent::middleware(),
            new HandleApiExceptions(),
            $circuitBreaker,
        ];
    }

    public function retryUntil(): DateTimeImmutable
    {
        return \now()->addHours(14)->toDateTimeImmutable();
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function handle(ProcessLeadConversionUseCase $useCase): void
    {
        try {
            $useCase->execute($this->submissionId, $this->actionId, $this->platform);
        } catch (AbstractDataException|UnsupportedConversionTypeException|ActionTypeMismatchException $e) {
            $this->fail($e);
        }
    }
}
