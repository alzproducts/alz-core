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
use App\Infrastructure\Jobs\AbstractClaimedActionJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use Override;

final class ProcessLeadConversionJob extends AbstractClaimedActionJob
{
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

    #[Override]
    protected function circuitBreaker(): ServiceCircuitBreaker
    {
        return ServiceCircuitBreaker::forAdPlatform($this->platform);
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
