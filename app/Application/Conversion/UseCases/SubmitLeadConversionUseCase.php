<?php

declare(strict_types=1);

namespace App\Application\Conversion\UseCases;

use App\Application\Contracts\ContactSubmission\ContactSubmissionActionRepositoryInterface;
use App\Application\Contracts\ContactSubmission\ContactSubmissionRepositoryInterface;
use App\Application\Contracts\Conversion\ConversionDispatcherInterface;
use App\Application\Contracts\Conversion\PotentialConversion\PotentialConversionAnnotationRepositoryInterface;
use App\Application\Contracts\DatabaseGatewayInterface;
use App\Application\Conversion\Commands\LeadConversionCommand;
use App\Application\Conversion\Enums\AdPlatform;
use App\Application\Conversion\Services\AdPlatformAdapterResolverService;
use App\Domain\ContactSubmission\Enums\ActionType;
use App\Domain\ContactSubmission\Exceptions\InvalidActionStageException;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\Conversion\Enums\ConversionType;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\Exceptions\Data\MalformedStoredDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Uuid;
use Psr\Log\LoggerInterface;

final readonly class SubmitLeadConversionUseCase
{
    public function __construct(
        private ContactSubmissionRepositoryInterface $submissionRepository,
        private ContactSubmissionActionRepositoryInterface $actionRepository,
        private PotentialConversionAnnotationRepositoryInterface $annotationRepository,
        private DatabaseGatewayInterface $database,
        private ConversionDispatcherInterface $dispatcher,
        private AdPlatformAdapterResolverService $adapterResolver,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws InvalidActionStageException When the lead is dismissed
     * @throws RecordNotFoundException
     * @throws InsufficientDataException
     * @throws DuplicateRecordException
     * @throws MalformedStoredDataException
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(Uuid $submissionId, bool $isPotentialQuote): void
    {
        $this->logger->info('Submitting lead conversion', $this->startLogContext($submissionId, $isPotentialQuote));

        $id = $submissionId->value;

        $submission = $this->submissionRepository->findById($id);

        $platforms = $this->eligiblePlatformsToDispatch($submission->attribution, ['submission_id' => $id]);
        if ($platforms === []) {
            return;
        }

        $actionIds = $this->writeActionsAndAnnotation($id, $isPotentialQuote, $platforms);

        $this->dispatchPerPlatform($submissionId, $platforms, $actionIds);

        $this->logDispatched($id, $actionIds);
    }

    /**
     * @return array{submission_id: string, is_potential_quote: bool}
     */
    private function startLogContext(Uuid $submissionId, bool $isPotentialQuote): array
    {
        return [
            'submission_id' => $submissionId->value,
            'is_potential_quote' => $isPotentialQuote,
        ];
    }

    /**
     * @param array<value-of<AdPlatform>, string> $actionIds
     */
    private function logDispatched(string $submissionId, array $actionIds): void
    {
        $this->logger->info('Lead conversion dispatched', [
            'submission_id' => $submissionId,
            'action_ids' => $actionIds,
            'platforms' => \array_keys($actionIds),
        ]);
    }

    /**
     * @param list<AdPlatform> $platforms
     *
     * @return array<value-of<AdPlatform>, string>
     *
     * @throws InvalidActionStageException When the lead is dismissed
     * @throws DuplicateRecordException
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     */
    private function writeActionsAndAnnotation(string $submissionId, bool $isPotentialQuote, array $platforms): array
    {
        return $this->database->transact(function () use ($submissionId, $isPotentialQuote, $platforms): array {
            $this->claimLead($submissionId, $isPotentialQuote);

            $actionIds = [];
            foreach ($platforms as $platform) {
                $actionIds[$platform->value] = $this->actionRepository->create(
                    $submissionId,
                    ActionType::LeadReceived,
                    $platform,
                );
            }

            return $actionIds;
        });
    }

    /**
     * @throws InvalidActionStageException When the lead is dismissed
     * @throws DuplicateRecordException
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     */
    private function claimLead(string $submissionId, bool $isPotentialQuote): void
    {
        if (! $this->annotationRepository->claimForSending($submissionId, $isPotentialQuote)) {
            throw new InvalidActionStageException(
                sourceId: $submissionId,
                action: ActionType::LeadReceived,
                currentStatus: null,
            );
        }
    }

    /**
     * @param list<AdPlatform>                    $platforms
     * @param array<value-of<AdPlatform>, string> $actionIds
     */
    private function dispatchPerPlatform(Uuid $submissionId, array $platforms, array $actionIds): void
    {
        foreach ($platforms as $platform) {
            $actionId = $actionIds[$platform->value] ?? null;
            if ($actionId === null) {
                continue;
            }

            $this->dispatcher->dispatchLeadConversion(new LeadConversionCommand(
                $submissionId,
                new Uuid($actionId),
                $platform,
            ));
        }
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

        $eligible = $this->adapterResolver->eligiblePlatforms(ConversionType::LeadReceived, $attribution);
        if ($eligible === []) {
            $this->logger->error('No ad platform supports this conversion — skipping upload', $logContext);

            return [];
        }

        if (\count($eligible) < \count($withClickId)) {
            $this->logger->info('Some ad platforms with a click ID do not support this conversion — skipping them', $logContext);
        }

        return $eligible;
    }
}
