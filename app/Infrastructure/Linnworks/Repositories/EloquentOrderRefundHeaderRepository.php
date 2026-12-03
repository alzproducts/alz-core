<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Repositories;

use App\Application\Contracts\Linnworks\OrderRefundHeaderRepositoryInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderRefundHeaderDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Linnworks\Models\LinnworksOrderRefundHeaderModel;
use App\Infrastructure\Repositories\AbstractEloquentRepository;

/**
 * Eloquent implementation of the Linnworks refund header store.
 *
 * @extends AbstractEloquentRepository<LinnworksOrderRefundHeaderDTO>
 */
final class EloquentOrderRefundHeaderRepository extends AbstractEloquentRepository implements OrderRefundHeaderRepositoryInterface
{
    /** @var class-string<LinnworksOrderRefundHeaderModel> */
    private const string MODEL_CLASS = LinnworksOrderRefundHeaderModel::class;

    private const string UPSERT_KEY = 'pk_refund_header_id';

    private const int UPSERT_CHUNK = 500;

    /**
     * {@inheritDoc}
     *
     * @param list<LinnworksOrderRefundHeaderDTO> $headers
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function upsertAll(array $headers): void
    {
        if ($headers === []) {
            return;
        }

        $rows = \array_map($this->entityToAttributes(...), $headers);
        // intentional: created_at is left out, so an update keeps the row's first-stored time.
        $update = [...\array_values(\array_diff(\array_keys($rows[0]), [self::UPSERT_KEY])), 'updated_at'];

        // intentional: upsertMany, not saveManyBulk — its per-row fallback swallows failures, and a sync must fail loudly.
        $this->eloquentGateway->transact(function () use ($rows, $update): void {
            foreach (\array_chunk($rows, self::UPSERT_CHUNK) as $chunk) {
                $this->eloquentGateway->upsertMany(self::MODEL_CLASS, $chunk, [self::UPSERT_KEY], $update);
            }
        });
    }

    /**
     * {@inheritDoc}
     *
     * @param list<int> $keepRefundHeaderIds
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteAllExcept(array $keepRefundHeaderIds): int
    {
        return $this->reconcileDelete(self::UPSERT_KEY, $keepRefundHeaderIds);
    }

    protected function getModelClass(): string
    {
        return self::MODEL_CLASS;
    }

    protected function getEntityIdentifier(object $entity): int
    {
        /** @var LinnworksOrderRefundHeaderDTO $entity */
        return $entity->pkRefundHeaderId;
    }

    /**
     * @param LinnworksOrderRefundHeaderDTO $entity
     *
     * @return array<string, mixed>
     */
    protected function entityToAttributes(object $entity): array
    {
        return [
            self::UPSERT_KEY => $this->getEntityIdentifier($entity),
            ...LinnworksOrderRefundHeaderModel::fromDomainAttributes($entity),
        ];
    }

    protected function getUpsertKeys(): array
    {
        return [self::UPSERT_KEY];
    }
}
