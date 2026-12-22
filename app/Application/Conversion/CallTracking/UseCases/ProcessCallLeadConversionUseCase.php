<?php

declare(strict_types=1);

namespace App\Application\Conversion\CallTracking\UseCases;

use App\Application\ContactSubmission\DTOs\ActionClaimDTO;
use App\Application\Contracts\Conversion\AdPlatformConversionAdapterInterface;
use App\Application\Contracts\Conversion\CallTracking\CallTrackingActionRepositoryInterface;
use App\Application\Contracts\Conversion\CallTracking\CallTrackingVisitRepositoryInterface;
use App\Application\Conversion\ConversionUploadDTO;
use App\Application\Conversion\Enums\AdPlatform;
use App\Application\Conversion\Services\AdPlatformAdapterResolverService;
use App\Application\Enums\ClaimedWrite;
use App\Domain\ContactSubmission\ValueObjects\ActionAttempts;
use App\Domain\Conversion\CallTracking\ValueObjects\CallTrackingVisit;
use App\Domain\Conversion\CallTracking\ValueObjects\PhoneNumberE164;
use App\Domain\Conversion\Enums\ConversionType;
use App\Domain\Conversion\Exceptions\UnsupportedConversionTypeException;
use App\Domain\Exceptions\Api\AuthenticationExpiredException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\InvalidApiRequestException;
use App\Domain\Exceptions\Api\InvalidApiResponseException;
use App\Domain\Exceptions\Api\PermanentApiFailure;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Api\TransientApiFailure;
use App\Domain\Exceptions\Data\AbstractDataException;
use App\Domain\Exceptions\Data\InsufficientDataException;
use App\Domain\Exceptions\Data\InvalidFormatException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Uuid;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final readonly class ProcessCallLeadConversionUseCase
{
    public function __construct(
        private CallTrackingVisitRepositoryInterface $visitRepository,
        private CallTrackingActionRepositoryInterface $actionRepository,
        private AdPlatformAdapterResolverService $adapterResolver,
        private HandleCallLeadConversionFailureUseCase $failureHandler,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws ExternalServiceUnavailableException
     * @throws PermanentApiFailure
     * @throws AbstractDataException
     * @throws UnsupportedConversionTypeException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    public function execute(string $visitId, string $actionId, string $callerPhone, AdPlatform $platform): void
    {
        $this->logger->info('Processing call lead conversion', $this->logContext($visitId, $actionId, $platform));

        $claim = $this->claimDueAction($visitId, $actionId);
        if ($claim === null) {
            return;
        }

        try {
            $this->upload($visitId, $actionId, $callerPhone, $platform);
        } catch (TransientApiFailure|PermanentApiFailure|AbstractDataException|UnsupportedConversionTypeException $e) {
            $this->handleUploadFailure($visitId, $actionId, $claim, $e);

            return;
        }

        $this->complete($visitId, $actionId, $platform, $claim->token);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function claimDueAction(string $visitId, string $actionId): ?ActionClaimDTO
    {
        $claim = $this->actionRepository->claim($actionId);

        if ($claim === null) {
            $this->logger->info('Call lead conversion action missing or not claimable — skipping', [
                'visit_id' => $visitId,
                'action_id' => $actionId,
            ]);

            return null;
        }

        if (new ActionAttempts($claim->attempts)->isPastLimit()) {
            $this->failureHandler->execute($visitId, $actionId, $claim->token, 'Attempt limit exceeded');

            return null;
        }

        return $claim;
    }

    /**
     * @throws ExternalServiceUnavailableException
     * @throws AuthenticationExpiredException
     * @throws InvalidApiRequestException
     * @throws InvalidApiResponseException
     * @throws UnsupportedConversionTypeException
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws InsufficientDataException
     * @throws InvalidFormatException
     */
    private function upload(string $visitId, string $actionId, string $callerPhone, AdPlatform $platform): void
    {
        $visit = $this->visitRepository->findById(new Uuid($visitId));
        $phone = PhoneNumberE164::from($callerPhone);
        $adapter = $this->adapterResolver->adapterFor($platform);

        $calledAt = $this->requireCallTime($actionId);

        $adapter->upload(ConversionType::LeadReceived, self::buildConversionUploadDTO($adapter, $visit, $phone, $calledAt));
    }

    /**
     * @throws ExternalServiceUnavailableException
     * @throws PermanentApiFailure
     * @throws AbstractDataException
     * @throws UnsupportedConversionTypeException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function handleUploadFailure(
        string $visitId,
        string $actionId,
        ActionClaimDTO $claim,
        TransientApiFailure|PermanentApiFailure|AbstractDataException|UnsupportedConversionTypeException $e,
    ): void {
        if ($e instanceof TransientApiFailure) {
            $this->retryLater($visitId, $actionId, $claim, $e);

            return;
        }

        if ($this->failureHandler->execute($visitId, $actionId, $claim->token, $e->getMessage()) === ClaimedWrite::Written) {
            throw $e;
        }
    }

    /**
     * @throws ExternalServiceUnavailableException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     */
    private function retryLater(string $visitId, string $actionId, ActionClaimDTO $claim, TransientApiFailure $e): void
    {
        $attempts = new ActionAttempts($claim->attempts);

        if ($attempts->isLast()) {
            $this->failureHandler->execute($visitId, $actionId, $claim->token, 'Retries exhausted: ' . $e->getMessage());

            return;
        }

        $delay = $attempts->retryDelay($e->retryAfter);
        if ($this->actionRepository->returnToPending($actionId, $claim->token, $delay) === ClaimedWrite::ClaimLost) {
            $this->logClaimLost($visitId, $actionId);

            return;
        }

        throw new ExternalServiceUnavailableException($e->serviceName, $delay, $e);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function complete(string $visitId, string $actionId, AdPlatform $platform, string $claimToken): void
    {
        if ($this->actionRepository->completeClaim($actionId, $claimToken) === ClaimedWrite::ClaimLost) {
            $this->logClaimLost($visitId, $actionId);

            return;
        }

        $this->logger->info('Call lead conversion uploaded', $this->logContext($visitId, $actionId, $platform));
    }

    /**
     * @return array{visit_id: string, action_id: string, platform: string}
     */
    private function logContext(string $visitId, string $actionId, AdPlatform $platform): array
    {
        return [
            'visit_id' => $visitId,
            'action_id' => $actionId,
            'platform' => $platform->value,
        ];
    }

    private function logClaimLost(string $visitId, string $actionId): void
    {
        $this->logger->warning('Call lead conversion action claim lost — write skipped', [
            'visit_id' => $visitId,
            'action_id' => $actionId,
        ]);
    }

    /**
     * @throws InsufficientDataException
     */
    private static function buildConversionUploadDTO(
        AdPlatformConversionAdapterInterface $adapter,
        CallTrackingVisit $visit,
        PhoneNumberE164 $phone,
        DateTimeImmutable $calledAt,
    ): ConversionUploadDTO {
        $clickId = $adapter->extractUnvalidatedClickId($visit->attribution);
        if ($clickId === null) {
            throw new InsufficientDataException('CallTrackingVisit', 'a click ID for the ad platform conversion upload');
        }

        return new ConversionUploadDTO(
            clickId: $clickId,
            email: null,
            convertedAt: $calledAt,
            value: null,
            phone: $phone->value,
        );
    }

    /**
     * @throws InsufficientDataException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function requireCallTime(string $actionId): DateTimeImmutable
    {
        return $this->actionRepository->findCallTime($actionId)
            ?? throw new InsufficientDataException('CallTrackingAction', 'a linked call for the conversion time');
    }
}
