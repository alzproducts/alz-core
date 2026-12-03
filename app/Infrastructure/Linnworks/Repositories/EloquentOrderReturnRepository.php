<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Repositories;

use App\Application\Contracts\Linnworks\OrderReturnRepositoryInterface;
use App\Application\Linnworks\DTOs\LinnworksOrderReturnDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Linnworks\Models\LinnworksOrderReturnModel;
use App\Infrastructure\Repositories\AbstractEloquentRepository;

/**
 * Eloquent implementation of the Linnworks return store.
 *
 * @extends AbstractEloquentRepository<LinnworksOrderReturnDTO>
 */
final class EloquentOrderReturnRepository extends AbstractEloquentRepository implements OrderReturnRepositoryInterface
{
    /** @var class-string<LinnworksOrderReturnModel> */
    private const string MODEL_CLASS = LinnworksOrderReturnModel::class;

    private const string UPSERT_KEY = 'pk_return_id';

    private const int UPSERT_CHUNK = 500;

    /**
     * {@inheritDoc}
     *
     * @param list<LinnworksOrderReturnDTO> $returns
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function upsertAll(array $returns): void
    {
        if ($returns === []) {
            return;
        }

        $rows = \array_map($this->entityToAttributes(...), $returns);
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
     * @param list<int> $keepReturnIds
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteAllExcept(array $keepReturnIds): int
    {
        return $this->reconcileDelete(self::UPSERT_KEY, $keepReturnIds);
    }

    protected function getModelClass(): string
    {
        return self::MODEL_CLASS;
    }

    protected function getEntityIdentifier(object $entity): int
    {
        /** @var LinnworksOrderReturnDTO $entity */
        return $entity->pkReturnId;
    }

    /**
     * @param LinnworksOrderReturnDTO $entity
     *
     * @return array<string, mixed>
     */
    protected function entityToAttributes(object $entity): array
    {
        return [
            self::UPSERT_KEY => $this->getEntityIdentifier($entity),
            ...LinnworksOrderReturnModel::fromDomainAttributes($entity),
        ];
    }

    protected function getUpsertKeys(): array
    {
        return [self::UPSERT_KEY];
    }
}
