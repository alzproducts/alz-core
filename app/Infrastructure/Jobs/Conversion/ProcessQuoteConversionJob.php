<?php

declare(strict_types=1);

namespace App\Infrastructure\Jobs\Conversion;

use App\Application\Conversion\Enums\AdPlatform;
use App\Application\Conversion\QuoteConversionDetailsDTO;
use App\Application\Conversion\UseCases\ProcessQuoteConversionUseCase;
use App\Domain\ContactSubmission\Exceptions\ActionTypeMismatchException;
use App\Domain\Conversion\Exceptions\UnsupportedConversionTypeException;
use App\Domain\Exceptions\Data\AbstractDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Jobs\AbstractClaimedActionJob;
use App\Infrastructure\Jobs\Enums\QueueName;
use App\Infrastructure\Jobs\Middleware\ServiceCircuitBreaker;
use Override;

final class ProcessQuoteConversionJob extends AbstractClaimedActionJob
{
    public function __construct(
        public readonly string $submissionId,
        public readonly string $actionId,
        public readonly float $value,
        public readonly string $convertedAt,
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
    public function handle(ProcessQuoteConversionUseCase $useCase): void
    {
        try {
            $useCase->execute(
                $this->submissionId,
                $this->actionId,
                new QuoteConversionDetailsDTO($this->value, $this->convertedAt),
                $this->platform,
            );
        } catch (AbstractDataException|UnsupportedConversionTypeException|ActionTypeMismatchException $e) {
            $this->fail($e);
        }
    }
}
