<?php

declare(strict_types=1);

namespace App\Application\Contracts\Conversion\CallTracking;

use App\Domain\Conversion\CallTracking\Exceptions\AmbiguousCallAttributionException;
use App\Domain\Conversion\CallTracking\ValueObjects\CallTrackingVisit;
use App\Domain\Conversion\CallTracking\ValueObjects\PhoneNumberE164;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Data\InvalidFormatException;
use App\Domain\ValueObjects\Uuid;
use DateTimeImmutable;
use RuntimeException;

interface CallTrackingVisitRepositoryInterface
{
    /**
     * @throws DatabaseExceptionInterface
     * @throws RuntimeException
     */
    public function save(CallTrackingVisit $visit): Uuid;

    /**
     * @throws DatabaseExceptionInterface
     * @throws InvalidFormatException
     * @throws RecordNotFoundException
     */
    public function findById(Uuid $id): CallTrackingVisit;

    /**
     * Call inside a transaction: it holds other requests for the same click ID until the transaction ends.
     *
     * @throws DatabaseExceptionInterface
     * @throws InvalidFormatException
     */
    public function findRecentByClickIdForUpdate(string $clickId, DateTimeImmutable $after): ?CallTrackingVisit;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function markSeen(Uuid $id, DateTimeImmutable $seenAt): void;

    /**
     * @return list<PhoneNumberE164>
     *
     * @throws DatabaseExceptionInterface
     * @throws InvalidFormatException
     */
    public function findNumbersShownSince(DateTimeImmutable $after): array;

    /**
     * @throws RecordNotFoundException
     * @throws AmbiguousCallAttributionException
     * @throws DatabaseExceptionInterface
     * @throws InvalidFormatException
     */
    public function findByCallId(Uuid $callId): CallTrackingVisit;
}
