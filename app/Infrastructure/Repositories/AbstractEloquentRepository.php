<?php

declare(strict_types=1);

namespace App\Infrastructure\Repositories;

use App\Application\Contracts\DatabaseGatewayInterface;
use App\Application\Contracts\RepositoryWriteInterface;
use App\Application\Results\SaveManyResult;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Contracts\EloquentDomainMappableInterface;
use App\Infrastructure\Persistence\EloquentGateway;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * @template T of object
 *
 * @implements RepositoryWriteInterface<T>
 */
abstract class AbstractEloquentRepository implements RepositoryWriteInterface
{
    public function __construct(
        protected readonly DatabaseGatewayInterface $gateway,
        protected readonly EloquentGateway $eloquentGateway,
    ) {}

    /**
     * @return class-string<Model>
     */
    abstract protected function getModelClass(): string;

    /**
     * @param T $entity
     */
    abstract protected function getEntityIdentifier(object $entity): int|string;

    /**
     * @param T $entity
     *
     * @return array<string, mixed>
     */
    abstract protected function entityToAttributes(object $entity): array;

    /**
     * @return list<string>
     */
    abstract protected function getUpsertKeys(): array;

    protected function getEntityTypeName(): string
    {
        $baseName = \class_basename($this->getModelClass());

        return \str_ends_with($baseName, 'Model')
            ? \mb_substr($baseName, 0, -5)
            : $baseName;
    }

    /**
     * @return list<string>
     */
    protected function getEagerLoadRelations(): array
    {
        return [];
    }

    protected function getLogMessageForFailedSave(): string
    {
        return "Failed to save {$this->getEntityTypeName()}";
    }

    /**
     * @param Model $model
     *
     * @return T
     *
     * @throws RuntimeException When model doesn't implement EloquentDomainMappableInterface
     */
    protected function mapModelToDomain(Model $model): object
    {
        if (! $model instanceof EloquentDomainMappableInterface) {
            throw new RuntimeException(\sprintf(
                '%s must implement EloquentDomainMappableInterface, or %s must override mapModelToDomain()',
                $model::class,
                static::class, // @phpstan-ignore symplify.forbiddenStaticClassConstFetch (class name for error message)
            ));
        }

        /** @var T */
        return $model->toDomain();
    }

    /**
     * {@inheritDoc}
     *
     * @param T $entity
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function save(object $entity): void
    {
        $this->eloquentGateway->upsertOne(
            modelClass: $this->getModelClass(),
            attributes: $this->entityToAttributes($entity),
            uniqueBy: $this->getUpsertKeys(),
        );
    }

    /**
     * @param list<T> $entities Entities to persist
     * @param callable(T): array<string, mixed> $entityToAttributes Maps entity to model attributes
     * @param list<string> $upsertKeys Columns that determine uniqueness (default: ['external_id'])
     * @param int $batchSize Rows per batch (default: 500)
     *
     * @throws ExternalServiceUnavailableException When database temporarily unavailable
     */
    public function saveManyBulk(
        array $entities,
        callable $entityToAttributes,
        array $upsertKeys = ['external_id'],
        int $batchSize = 500,
    ): SaveManyResult {
        if ($entities === []) {
            return new SaveManyResult(succeeded: 0, failed: 0, failedReferences: []);
        }

        $rows = \array_map($entityToAttributes, $entities);

        return $this->eloquentGateway->batchUpsertMany(
            modelClass: $this->getModelClass(),
            rows: $rows,
            uniqueBy: $upsertKeys,
            batchSize: $batchSize,
        );
    }

    /**
     * {@inheritDoc}
     *
     * @throws ExternalServiceUnavailableException When database temporarily unavailable (bubbled for job retry)
     */
    public function saveMany(array $entities): SaveManyResult
    {
        $succeeded = 0;
        $failed = 0;
        $failedReferences = [];

        foreach ($entities as $entity) {
            try {
                $this->save($entity);
                $succeeded++;
            } catch (ExternalServiceUnavailableException $e) {
                throw $e;
            } catch (DatabaseOperationFailedException|DuplicateRecordException $e) {
                $failed++;
                $failedReferences[] = $this->logAndTrackSaveFailure($entity, $e);
            }
        }

        return new SaveManyResult(succeeded: $succeeded, failed: $failed, failedReferences: $failedReferences);
    }

    /**
     * @param T $entity
     */
    private function logAndTrackSaveFailure(
        object $entity,
        DatabaseOperationFailedException|DuplicateRecordException $e,
    ): int|string {
        $identifier = $this->getEntityIdentifier($entity);

        if ($e instanceof DuplicateRecordException) {
            Log::error("{$this->getEntityTypeName()} has duplicate unique value - fix in source system", [
                'identifier' => $identifier,
                'constraint' => $e->constraint,
                'table' => $e->table,
            ]);
        } else {
            Log::error($this->getLogMessageForFailedSave(), [
                'identifier' => $identifier,
                'entity_type' => $this->getEntityTypeName(),
                'error' => $e->getMessage(),
            ]);
        }
        return $identifier;
    }

    /**
     * @param list<int|string> $idsToKeep
     *
     * @return int Number of rows deleted
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    protected function reconcileDelete(string $column, array $idsToKeep): int
    {
        if ($idsToKeep === []) {
            return 0;
        }

        return $this->eloquentGateway->reconcileWhereNotIn(
            $this->getModelClass(),
            $column,
            $idsToKeep,
        );
    }
}
