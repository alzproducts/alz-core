<?php

declare(strict_types=1);

namespace App\Application\Conversion\CallTracking\UseCases;

use App\Application\Contracts\Conversion\CallTracking\CallConversionDispatcherInterface;
use App\Application\Contracts\Conversion\CallTracking\CallTrackingActionRepositoryInterface;
use App\Application\Contracts\Conversion\PotentialConversion\PotentialConversionAnnotationRepositoryInterface;
use App\Application\Contracts\DatabaseGatewayInterface;
use App\Application\Conversion\CallTracking\Commands\CallLeadConversionCommand;
use App\Application\Conversion\Enums\AdPlatform;
use App\Application\Conversion\Services\AdPlatformAdapterResolverService;
use App\Domain\ContactSubmission\Enums\ActionType;
use App\Domain\ContactSubmission\Exceptions\InvalidActionStageException;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\Conversion\CallTracking\ValueObjects\CallTrackingVisit;
use App\Domain\Conversion\CallTracking\ValueObjects\PhoneNumberE164;
use App\Domain\Conversion\Enums\ConversionType;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Uuid;
use Psr\Log\LoggerInterface;
use Webmozart\Assert\Assert;

final readonly class SubmitCallLeadConversionUseCase
{
    public function __construct(
        private CallTrackingActionRepositoryInterface $actionRepository,
        private PotentialConversionAnnotationRepositoryInterface $annotationRepository,
        private DatabaseGatewayInterface $database,
        private CallConversionDispatcherInterface $dispatcher,
        private AdPlatformAdapterResolverService $adapterResolver,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws InvalidActionStageException When the lead is dismissed
     * @throws InsufficientDataException
     * @throws DuplicateRecordException
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     */
    public function execute(CallTrackingVisit $visit, Uuid $callId, PhoneNumberE164 $callerPhone, bool $isPotentialQuote): void
    {
        $this->logger->info('Submitting call lead conversion', $this->startLogContext($visit, $callId, $isPotentialQuote));

        $visitId = self::requireId($visit);

        $platforms = $this->eligiblePlatformsToDispatch(
            $visit->attribution,
            ['visit_id' => $visitId->value, 'call_id' => $callId->value],
        );
        if ($platforms === []) {
            return;
        }

        $actionIds = $this->writeActionsAndAnnotation($visitId, $callId, $isPotentialQuote, $platforms);

        $this->dispatchPerPlatform($visitId, $callerPhone, $platforms, $actionIds);

        $this->logDispatched($visitId, $actionIds);
    }

    /**
     * @return array{visit_id: string|null, call_id: string, is_potential_quote: bool}
     */
    private function startLogContext(CallTrackingVisit $visit, Uuid $callId, bool $isPotentialQuote): array
    {
        return [
            'visit_id' => $visit->id?->value,
            'call_id' => $callId->value,
            'is_potential_quote' => $isPotentialQuote,
        ];
    }

    /**
     * @param array<value-of<AdPlatform>, Uuid> $actionIds
     */
    private function logDispatched(Uuid $visitId, array $actionIds): void
    {
        $this->logger->info('Call lead conversion dispatched', [
            'visit_id' => $visitId->value,
            'action_ids' => \array_map(static fn(Uuid $id): string => $id->value, $actionIds),
            'platforms' => \array_keys($actionIds),
        ]);
    }

    /**
     * @param  list<AdPlatform>  $platforms
     * @return array<value-of<AdPlatform>, Uuid>
     *
     * @throws InvalidActionStageException When the lead is dismissed
     * @throws DuplicateRecordException
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     */
    private function writeActionsAndAnnotation(Uuid $visitId, Uuid $callId, bool $isPotentialQuote, array $platforms): array
    {
        return $this->database->transact(function () use ($visitId, $callId, $isPotentialQuote, $platforms): array {
            $this->claimLead($callId, $isPotentialQuote);

            $actionIds = [];
            foreach ($platforms as $platform) {
                $actionIds[$platform->value] = $this->actionRepository->create($visitId, $callId, $platform);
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
    private function claimLead(Uuid $callId, bool $isPotentialQuote): void
    {
        if (! $this->annotationRepository->claimForSending($callId->value, $isPotentialQuote)) {
            throw new InvalidActionStageException(
                sourceId: $callId->value,
                action: ActionType::LeadReceived,
                currentStatus: null,
            );
        }
    }

    /**
     * @param  list<AdPlatform>                    $platforms
     * @param  array<value-of<AdPlatform>, Uuid>   $actionIds
     */
    private function dispatchPerPlatform(Uuid $visitId, PhoneNumberE164 $callerPhone, array $platforms, array $actionIds): void
    {
        foreach ($platforms as $platform) {
            $actionId = $actionIds[$platform->value] ?? null;
            if ($actionId === null) {
                continue;
            }

            $this->dispatcher->dispatchCallLeadConversion(new CallLeadConversionCommand(
                $visitId,
                $actionId,
                $callerPhone,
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
            throw new InsufficientDataException('CallTrackingVisit', 'a gclid or msclkid for conversion tracking');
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

    private static function requireId(CallTrackingVisit $visit): Uuid
    {
        Assert::notNull($visit->id, 'CallTrackingVisit loaded from repository must have an id');

        return $visit->id;
    }
}
