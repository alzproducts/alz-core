<?php

declare(strict_types=1);

namespace App\Application\Conversion\UseCases;

use App\Application\Contracts\ContactSubmission\ContactSubmissionActionRepositoryInterface;
use App\Application\Contracts\ContactSubmission\ContactSubmissionRepositoryInterface;
use App\Application\Contracts\Conversion\ConversionDispatcherInterface;
use App\Application\Conversion\Commands\QuoteConversionCommand;
use App\Application\Conversion\Enums\AdPlatform;
use App\Application\Conversion\Services\AdPlatformAdapterResolverService;
use App\Domain\ContactSubmission\Enums\ActionType;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\Conversion\Enums\ConversionType;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\ValueObjects\Uuid;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class SubmitQuoteConversionUseCase
{
    public function __construct(
        private ContactSubmissionRepositoryInterface $submissionRepository,
        private ContactSubmissionActionRepositoryInterface $actionRepository,
        private ConversionDispatcherInterface $dispatcher,
        private AdPlatformAdapterResolverService $adapterResolver,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws RecordNotFoundException
     * @throws InsufficientDataException
     * @throws DuplicateRecordException
     * @throws MalformedStoredDataException
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(string $submissionId, Money $value, DateTimeImmutable $convertedAt): void
    {
        $this->logSubmitting($submissionId, $value, $convertedAt);

        $submission = $this->submissionRepository->findById($submissionId);

        $platforms = $this->eligiblePlatformsToDispatch($submission->attribution, ['submission_id' => $submissionId]);
        if ($platforms === []) {
            return;
        }

        $this->ensureLeadCompleted($submissionId);

        foreach ($platforms as $platform) {
            $this->dispatchForPlatform($submissionId, $value, $convertedAt, $platform);
        }
    }

    private function logSubmitting(string $submissionId, Money $value, DateTimeImmutable $convertedAt): void
    {
        $this->logger->info('Submitting quote conversion', [
            'submission_id' => $submissionId,
            'value' => $value->toNet(),
            'converted_at' => $convertedAt->format(DateTimeImmutable::ATOM),
        ]);
    }

    /**
     * @throws DuplicateRecordException
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     */
    private function dispatchForPlatform(string $submissionId, Money $value, DateTimeImmutable $convertedAt, AdPlatform $platform): void
    {
        $actionId = $this->actionRepository->createQuoteAction($submissionId, $platform, $value, $convertedAt);

        $this->dispatcher->dispatchQuoteConversion(new QuoteConversionCommand(
            submissionId: Uuid::fromTrusted($submissionId),
            actionId: Uuid::fromTrusted($actionId),
            value: $value,
            convertedAt: $convertedAt,
            platform: $platform,
        ));

        $this->logger->info('Quote conversion dispatched', [
            'submission_id' => $submissionId,
            'action_id' => $actionId,
            'platform' => $platform->value,
        ]);
    }

    /**
     * @param array<string, mixed> $logContext
     *
     * @return list<AdPlatform>
     *
     * @throws InsufficientDataException
     */
    private function eligiblePlatformsToDispatch(MarketingAttribution $attribution, array $logContext): array
    {
        $withClickId = $this->adapterResolver->platformsWithClickId($attribution);
        if ($withClickId === []) {
            throw new InsufficientDataException('ContactSubmission', 'a gclid or msclkid for conversion tracking');
        }

        $eligible = $this->adapterResolver->eligiblePlatforms(ConversionType::QuoteIssued, $attribution);
        if ($eligible === []) {
            $this->logger->error('No ad platform supports quote conversions — skipping upload', $logContext);

            return [];
        }

        if (\count($eligible) < \count($withClickId)) {
            $this->logger->info('Some ad platforms with a click ID do not support quote conversions — skipping them', $logContext);
        }

        return $eligible;
    }

    /**
     * @throws InsufficientDataException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function ensureLeadCompleted(string $submissionId): void
    {
        if (! $this->actionRepository->hasCompletedAction($submissionId, ActionType::LeadReceived)) {
            throw new InsufficientDataException('ContactSubmission', 'a completed lead action before issuing a quote');
        }
    }
}
