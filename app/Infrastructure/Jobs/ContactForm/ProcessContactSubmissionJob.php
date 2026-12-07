<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\ContactForm;

use App\Application\ContactSubmission\UseCases\ProcessContactSubmissionUseCase;
use App\Domain\ContactSubmission\Exceptions\ActionTypeMismatchException;
use App\Domain\Exceptions\Data\AbstractDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Jobs\AbstractJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\HandleApiExceptions;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use DateTimeImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use RuntimeException;

final class ProcessContactSubmissionJob extends AbstractJob implements ShouldBeUnique
{
    public int $tries = 5;

    public int $maxExceptions = 5;

    public const int TIMEOUT_SECONDS = 75;

    public int $timeout = self::TIMEOUT_SECONDS;

    /**
     * @var array<int>
     */
    public array $backoff = [60, 300, 3600, 43200];

    public int $uniqueFor = 300;

    public function __construct(
        public readonly string $submissionId,
        public readonly string $actionId,
    ) {
        $this->onQueue(QueueName::Default->value);
    }

    public function uniqueId(): string
    {
        return $this->submissionId;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [
            ...parent::middleware(),
            // intentional: outside the breaker, so the breaker still counts transients carrying retryAfter
            new HandleApiExceptions(),
            ServiceCircuitBreaker::helpscout(),
        ];
    }

    public function retryUntil(): DateTimeImmutable
    {
        return \now()->addHours(14)->toDateTimeImmutable();
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws RuntimeException
     */
    public function handle(ProcessContactSubmissionUseCase $useCase): void
    {
        try {
            $useCase->execute($this->submissionId, $this->actionId);
        } catch (ActionTypeMismatchException|AbstractDataException $e) {
            $this->fail($e);
        }
    }
}
