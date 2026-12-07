<?php

declare(strict_types=1);

namespace App\Application\ContactSubmission\UseCases;

use App\Application\Contracts\ContactSubmission\ContactSubmissionDashboardQueryRepositoryInterface;
use App\Application\Contracts\Conversion\PotentialConversion\PotentialConversionAnnotationRepositoryInterface;
use App\Domain\ContactSubmission\Enums\ActionType;
use App\Domain\ContactSubmission\Exceptions\InvalidActionStageException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Guid;
use Psr\Log\LoggerInterface;

final readonly class DismissContactSubmissionUseCase
{
    public function __construct(
        private ContactSubmissionDashboardQueryRepositoryInterface $dashboardQueryRepository,
        private PotentialConversionAnnotationRepositoryInterface $annotationRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws RecordNotFoundException
     * @throws InvalidActionStageException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(Guid $sourceId): void
    {
        $this->logger->info('Dismissing contact submission', [
            'source_id' => $sourceId->value,
        ]);

        $id = $sourceId->value;

        $this->ensureInTriageStage($id);

        $this->annotationRepository->markDismissed($id);

        $this->logger->info('Dismissed contact submission', [
            'source_id' => $id,
        ]);
    }

    /**
     * @throws RecordNotFoundException
     * @throws InvalidActionStageException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function ensureInTriageStage(string $sourceId): void
    {
        $stage = $this->dashboardQueryRepository->findStageById($sourceId);

        if ($stage->hasLeadAction()) {
            throw new InvalidActionStageException(
                sourceId: $sourceId,
                action: ActionType::LeadReceived,
                currentStatus: $stage->leadStatus,
            );
        }
    }
}
