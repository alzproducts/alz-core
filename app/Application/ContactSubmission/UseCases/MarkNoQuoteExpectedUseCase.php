<?php

declare(strict_types=1);

namespace App\Application\ContactSubmission\UseCases;

use App\Application\Contracts\ContactSubmission\ContactSubmissionDashboardQueryRepositoryInterface;
use App\Application\Contracts\Conversion\PotentialConversion\PotentialConversionAnnotationRepositoryInterface;
use App\Domain\ContactSubmission\Enums\ActionStatus;
use App\Domain\ContactSubmission\Enums\ActionType;
use App\Domain\ContactSubmission\Exceptions\InvalidActionStageException;
use App\Domain\ContactSubmission\Exceptions\OperationNotSupportedForSourceException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Guid;
use Psr\Log\LoggerInterface;

final readonly class MarkNoQuoteExpectedUseCase
{
    public function __construct(
        private ContactSubmissionDashboardQueryRepositoryInterface $dashboardQueryRepository,
        private PotentialConversionAnnotationRepositoryInterface $annotationRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws RecordNotFoundException
     * @throws OperationNotSupportedForSourceException
     * @throws InvalidActionStageException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(Guid $submissionId): void
    {
        $this->logger->info('Marking contact submission no-quote-expected', [
            'source_id' => $submissionId->value,
        ]);

        $id = $submissionId->value;

        $this->ensureFormRowAwaitingQuote($id);

        $this->writeAnnotationAndLog($id);
    }

    /**
     * @throws RecordNotFoundException
     * @throws OperationNotSupportedForSourceException
     * @throws InvalidActionStageException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function ensureFormRowAwaitingQuote(string $sourceId): void
    {
        $stage = $this->dashboardQueryRepository->findStageById($sourceId);

        if (!$stage->isForm()) {
            throw new OperationNotSupportedForSourceException(
                sourceId: $sourceId,
                source: $stage->source,
                operation: 'markNoQuoteExpected',
            );
        }

        $this->ensureAwaitingQuoteStage($sourceId, $stage->leadStatus, $stage->quoteStatus);
    }

    /**
     * @throws InvalidActionStageException
     */
    private function ensureAwaitingQuoteStage(string $sourceId, ?ActionStatus $leadStatus, ?ActionStatus $quoteStatus): void
    {
        if ($leadStatus !== ActionStatus::Completed) {
            throw new InvalidActionStageException(
                sourceId: $sourceId,
                action: ActionType::LeadReceived,
                currentStatus: $leadStatus,
            );
        }

        if ($quoteStatus !== null) {
            throw new InvalidActionStageException(
                sourceId: $sourceId,
                action: ActionType::QuoteIssued,
                currentStatus: $quoteStatus,
            );
        }
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function writeAnnotationAndLog(string $sourceId): void
    {
        $updated = $this->annotationRepository->markNoQuoteExpected($sourceId);

        if (!$updated) {
            $this->logger->warning('markNoQuoteExpected atomic guard fired — concurrent quote action blocked the write', [
                'source_id' => $sourceId,
            ]);

            return;
        }

        $this->logger->info('Marked contact submission no-quote-expected', [
            'source_id' => $sourceId,
        ]);
    }
}
