<?php

declare(strict_types=1);

namespace App\Infrastructure\Conversion\CallTracking\Repositories;

use App\Application\Contracts\Conversion\CallTracking\CallTrackingVisitRepositoryInterface;
use App\Domain\Conversion\CallTracking\Exceptions\AmbiguousCallAttributionException;
use App\Domain\Conversion\CallTracking\ValueObjects\CallTrackingVisit;
use App\Domain\Conversion\CallTracking\ValueObjects\PhoneNumberE164;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Data\InvalidFormatException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Uuid;
use App\Infrastructure\Conversion\CallTracking\CallAttributionWindowSql;
use App\Infrastructure\Conversion\CallTracking\Models\CallTrackingVisitModel;
use App\Infrastructure\Database\DatabaseGateway;
use App\Infrastructure\Persistence\EloquentGateway;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Override;

final readonly class EloquentCallTrackingVisitRepository implements CallTrackingVisitRepositoryInterface
{
    private const string TABLE = 'customer_service.call_tracking_visits';

    private const array CLICK_ID_COLUMNS = ['gclid', 'msclkid'];

    private const int MATCHES_PROVING_AMBIGUITY = 2;

    public function __construct(
        private EloquentGateway $gateway,
        private DatabaseGateway $databaseGateway,
        private int $attributionWindowHours,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function save(CallTrackingVisit $visit): Uuid
    {
        $id = $this->gateway->insertOne(
            CallTrackingVisitModel::class,
            CallTrackingVisitModel::fromDomainAttributes($visit),
        );

        return new Uuid($id);
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidFormatException If stored data bypasses VO guards
     * @throws RecordNotFoundException
     */
    public function findById(Uuid $id): CallTrackingVisit
    {
        /** @var CallTrackingVisit */
        return $this->gateway->findOrFail(
            CallTrackingVisitModel::class,
            'id',
            $id->value,
            entityTypeName: 'CallTrackingVisit',
            mapper: static fn(CallTrackingVisitModel $m): CallTrackingVisit => $m->toDomain(),
        );
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidFormatException If stored data bypasses VO guards
     */
    public function findRecentByClickIdForUpdate(string $clickId, DateTimeImmutable $after): ?CallTrackingVisit
    {
        $this->serialiseRequestsFor($clickId);

        $lastShownAt = CallAttributionWindowSql::visitLastShownAt(self::TABLE);

        /** @var CallTrackingVisit|null */
        return $this->gateway->query(static function () use ($clickId, $after, $lastShownAt): ?CallTrackingVisit {
            $model = CallTrackingVisitModel::query()
                ->where(static function (Builder $q) use ($clickId): void {
                    foreach (self::CLICK_ID_COLUMNS as $column) {
                        $q->orWhere($column, $clickId);
                    }
                })
                ->whereRaw("{$lastShownAt} > ?", [self::timestampTz($after)])
                ->orderByRaw("{$lastShownAt} DESC")
                ->lockForUpdate()
                ->first();

            return $model?->toDomain();
        });
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    #[Override]
    public function markSeen(Uuid $id, DateTimeImmutable $seenAt): void
    {
        $this->gateway->updateWhere(
            CallTrackingVisitModel::class,
            'id',
            $id->value,
            ['last_seen_at' => self::timestampTz($seenAt)],
        );
    }

    /**
     * @return list<PhoneNumberE164>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidFormatException If stored data bypasses VO guards
     */
    #[Override]
    public function findNumbersShownSince(DateTimeImmutable $after): array
    {
        $lastShownAt = CallAttributionWindowSql::visitLastShownAt(self::TABLE);

        return $this->gateway->query(static fn(): array => \array_values(
            CallTrackingVisitModel::query()
                ->select('tracking_number_shown')
                ->distinct()
                ->whereRaw("{$lastShownAt} > ?", [self::timestampTz($after)])
                ->get()
                ->map(static fn(CallTrackingVisitModel $visit): PhoneNumberE164 => PhoneNumberE164::from($visit->tracking_number_shown))
                ->all(),
        ));
    }

    /**
     * Two first requests for one click ID find no row to lock, so the lock is on the click ID itself.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function serialiseRequestsFor(string $clickId): void
    {
        $this->databaseGateway->runSql('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$clickId]);
    }

    /**
     * Keeps the offset: Laravel formats a DateTimeInterface binding without one.
     */
    private static function timestampTz(DateTimeImmutable $moment): string
    {
        return $moment->format('Y-m-d H:i:s.uP');
    }

    /**
     * @throws RecordNotFoundException When no unique visit matches the call
     * @throws AmbiguousCallAttributionException When more than one visit matches within the attribution window
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws InvalidFormatException If stored data bypasses VO guards
     */
    #[Override]
    public function findByCallId(Uuid $callId): CallTrackingVisit
    {
        $matches = $this->fetchVisitsMatchingCall($callId);

        return self::ensureUniqueMatch($matches, $callId)->toDomain();
    }

    /**
     * @return list<CallTrackingVisitModel>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function fetchVisitsMatchingCall(Uuid $callId): array
    {
        $windowHours = $this->attributionWindowHours;

        /** @var list<CallTrackingVisitModel> */
        return $this->gateway->query(
            static fn(): array => CallTrackingVisitModel::query()
                ->select('customer_service.call_tracking_visits.*')
                ->join(
                    'customer_service.call_tracking_calls',
                    static fn(JoinClause $join) => self::applyTemporalTrackingNumberJoin($join, $windowHours),
                )
                ->where('customer_service.call_tracking_calls.id', $callId->value)
                ->limit(self::MATCHES_PROVING_AMBIGUITY)
                ->get()
                ->all(),
        );
    }

    private static function applyTemporalTrackingNumberJoin(JoinClause $join, int $windowHours): JoinClause
    {
        return $join
            ->on(
                'customer_service.call_tracking_calls.tracking_number_dialled',
                '=',
                'customer_service.call_tracking_visits.tracking_number_shown',
            )
            ->whereRaw(
                CallAttributionWindowSql::callFallsInVisitWindow('customer_service.call_tracking_calls', self::TABLE),
                [$windowHours],
            );
    }

    /**
     * @param list<CallTrackingVisitModel> $matches
     *
     * @throws RecordNotFoundException
     * @throws AmbiguousCallAttributionException
     */
    private static function ensureUniqueMatch(array $matches, Uuid $callId): CallTrackingVisitModel
    {
        if ($matches === []) {
            throw new RecordNotFoundException('CallTrackingVisit', $callId->value);
        }

        if (\count($matches) >= self::MATCHES_PROVING_AMBIGUITY) {
            throw new AmbiguousCallAttributionException($callId->value);
        }

        return $matches[0];
    }
}
