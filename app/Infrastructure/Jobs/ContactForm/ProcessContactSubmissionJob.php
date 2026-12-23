<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\ContactForm;

use App\Application\ContactSubmission\UseCases\ProcessContactSubmissionUseCase;
use App\Domain\ContactSubmission\Exceptions\ActionTypeMismatchException;
use App\Domain\Exceptions\Data\AbstractDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Jobs\AbstractClaimedActionJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use Override;
use RuntimeException;

final class ProcessContactSubmissionJob extends AbstractClaimedActionJob
{
    public const int TIMEOUT_SECONDS = 75;

    public int $timeout = self::TIMEOUT_SECONDS;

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

    #[Override]
    protected function circuitBreaker(): ServiceCircuitBreaker
    {
        return ServiceCircuitBreaker::helpscout();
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
