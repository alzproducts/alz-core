<?php

declare(strict_types=1);

namespace App\Application\Conversion\CallTracking\UseCases;

use App\Application\Contracts\Conversion\CallTracking\CallTrackingNumberRepositoryInterface;
use App\Application\Contracts\Conversion\CallTracking\CallTrackingVisitRepositoryInterface;
use App\Application\Contracts\DatabaseGatewayInterface;
use App\Application\Conversion\CallTracking\Commands\AssignTrackingNumberCommand;
use App\Application\Conversion\CallTracking\Results\AssignTrackingNumberResult;
use App\Domain\ContactSubmission\ValueObjects\MarketingAttribution;
use App\Domain\Conversion\CallTracking\Exceptions\CallTrackingNumberPoolEmptyException;
use App\Domain\Conversion\CallTracking\ValueObjects\CallTrackingVisit;
use App\Domain\Conversion\CallTracking\ValueObjects\PhoneNumberE164;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Data\InvalidFormatException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use DateMalformedStringException;
use DateTimeImmutable;
use LogicException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Webmozart\Assert\Assert;

final readonly class AssignTrackingNumberUseCase
{
    public function __construct(
        private CallTrackingVisitRepositoryInterface $visitRepository,
        private CallTrackingNumberRepositoryInterface $numberRepository,
        private DatabaseGatewayInterface $dbGateway,
        private LoggerInterface $logger,
        private PhoneNumberE164 $defaultBusinessPhoneNumber,
        private int $attributionWindowHours,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DateMalformedStringException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidFormatException
     * @throws RuntimeException
     */
    public function execute(AssignTrackingNumberCommand $command): AssignTrackingNumberResult
    {
        $this->logger->info('Tracking number assignment requested', $this->requestLogContext($command));

        if (! $command->marketingConsentGranted) {
            return $this->defaultResult('Marketing consent denied, returning default tracking number');
        }

        $now = new DateTimeImmutable();

        return $this->dbGateway->transact(
            fn(): AssignTrackingNumberResult => $this->reusedResultFor($command->attribution, $now)
                ?? $this->assignFromPool($command, $now),
        );
    }

    /**
     * @return array{has_consent: bool, has_gclid: bool, has_msclkid: bool}
     */
    private function requestLogContext(AssignTrackingNumberCommand $command): array
    {
        return [
            'has_consent' => $command->marketingConsentGranted,
            'has_gclid' => $command->attribution->gclid !== null,
            'has_msclkid' => $command->attribution->msclkid !== null,
        ];
    }

    private function poolEmptyResult(AssignTrackingNumberCommand $command): AssignTrackingNumberResult
    {
        $exception = new CallTrackingNumberPoolEmptyException(
            hadClickId: $command->attribution->primaryClickId() !== null,
            attributionWindowHours: $this->attributionWindowHours,
        );

        $this->logger->error($exception->getMessage(), $exception->context());
        \report($exception);

        return new AssignTrackingNumberResult($this->defaultBusinessPhoneNumber, null);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DateMalformedStringException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidFormatException
     */
    private function reusedResultFor(MarketingAttribution $attribution, DateTimeImmutable $now): ?AssignTrackingNumberResult
    {
        $clickId = $attribution->primaryClickId();
        if ($clickId === null) {
            return null;
        }

        $existing = $this->visitRepository->findRecentByClickIdForUpdate($clickId, $this->windowStart($now));

        return $existing === null ? null : $this->reuseExistingVisit($existing, $now);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function reuseExistingVisit(CallTrackingVisit $existing, DateTimeImmutable $now): AssignTrackingNumberResult
    {
        Assert::notNull($existing->id);

        $this->visitRepository->markSeen($existing->id, $now);

        $this->logger->info('Reusing tracking number from recent visit within attribution window', [
            'visit_id' => $existing->id->value,
        ]);

        return new AssignTrackingNumberResult($existing->trackingNumberShown, $existing->id);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DateMalformedStringException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidFormatException
     * @throws RuntimeException
     */
    private function assignFromPool(AssignTrackingNumberCommand $command, DateTimeImmutable $now): AssignTrackingNumberResult
    {
        $pool = $this->numberRepository->findAllActive();
        if ($pool === []) {
            return $this->poolEmptyResult($command);
        }

        $selected = $this->selectFromPool($pool, $now);
        $visitId = $this->visitRepository->save(self::buildVisit($command, $selected));

        $this->logger->info('Tracking number assigned and visit persisted', [
            'visit_id' => $visitId->value,
        ]);

        return new AssignTrackingNumberResult($selected, $visitId);
    }

    /**
     * @param non-empty-list<PhoneNumberE164> $pool
     *
     * @throws DatabaseOperationFailedException
     * @throws DateMalformedStringException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidFormatException
     */
    private function selectFromPool(array $pool, DateTimeImmutable $now): PhoneNumberE164
    {
        // intentional: the counter update locks its row until commit, so it must run before the live-number read to stop two requests picking one number
        $counter = $this->numberRepository->incrementAndGetCounterAtomically();
        $candidates = $this->withoutLiveNumbers($pool, $now);

        return $candidates[$counter % \count($candidates)]
            ?? throw new LogicException('Pool index out of bounds — unreachable given modulo math.');
    }

    /**
     * @param non-empty-list<PhoneNumberE164> $pool
     *
     * @return non-empty-list<PhoneNumberE164>
     *
     * @throws DatabaseOperationFailedException
     * @throws DateMalformedStringException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidFormatException
     */
    private function withoutLiveNumbers(array $pool, DateTimeImmutable $now): array
    {
        $live = \array_map(
            static fn(PhoneNumberE164 $number): string => $number->value,
            $this->visitRepository->findNumbersShownSince($this->windowStart($now)),
        );

        $free = \array_values(\array_filter(
            $pool,
            static fn(PhoneNumberE164 $number): bool => ! \in_array($number->value, $live, true),
        ));

        return $free === [] ? $this->sharedPool($pool) : $free;
    }

    /**
     * @param non-empty-list<PhoneNumberE164> $pool
     *
     * @return non-empty-list<PhoneNumberE164>
     */
    private function sharedPool(array $pool): array
    {
        $this->logger->warning('Every tracking number has a live visit, sharing one', [
            'pool_size' => \count($pool),
        ]);

        return $pool;
    }

    /** @throws DateMalformedStringException */
    private function windowStart(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->modify("-{$this->attributionWindowHours} hours");
    }

    private static function buildVisit(AssignTrackingNumberCommand $command, PhoneNumberE164 $selected): CallTrackingVisit
    {
        return new CallTrackingVisit(
            attribution: $command->attribution,
            marketingConsentGranted: $command->marketingConsentGranted,
            trackingNumberShown: $selected,
            ipAddress: $command->ipAddress,
            userAgent: $command->userAgent,
        );
    }

    private function defaultResult(string $reason): AssignTrackingNumberResult
    {
        $this->logger->info($reason);

        return new AssignTrackingNumberResult($this->defaultBusinessPhoneNumber, null);
    }
}
