<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Contracts\DatabaseGatewayInterface;
use App\Application\Results\SaveManyResult;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\RecordNotFoundException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\PaginatedList;
use Closure;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use RuntimeException;

final readonly class EloquentGateway
{
    public function __construct(
        private DatabaseGatewayInterface $dbGateway,
    ) {}

    /**
     * @template T
     *
     * @param-immediately-invoked-callable $callback
     * @param Closure(): T $callback
     *
     * @return T
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function query(Closure $callback): mixed
    {
        return $this->dbGateway->query($callback);
    }

    /**
     * @template T
     *
     * @param-immediately-invoked-callable $callback
     * @param Closure(): T $callback
     * @param int $attempts
     *
     * @return T
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function transact(Closure $callback, int $attempts = 1): mixed
    {
        return $this->dbGateway->transact($callback, $attempts);
    }

    /**
     * @param class-string<Model> $modelClass
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function exists(string $modelClass, string $column, int|string $value): bool
    {
        return $this->dbGateway->query(
            static fn(): bool => $modelClass::query()
                ->where($column, $value)
                ->exists(),
        );
    }

    /**
     * @template TModel of Model
     *
     * @param class-string<TModel> $modelClass
     * @param list<string> $relations
     *
     * @return TModel|null
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function find(
        string $modelClass,
        string $column,
        int|string $value,
        array $relations = [],
    ): ?Model {
        /** @var TModel|null */
        return $this->dbGateway->query(
            static function () use ($modelClass, $column, $value, $relations): ?Model {
                $query = $modelClass::query()->where($column, $value);

                if ($relations !== []) {
                    $query->with($relations);
                }

                return $query->first();
            },
        );
    }

    /**
     * @template TModel of Model
     * @template TResult
     *
     * @param class-string<TModel> $modelClass
     * @param list<string> $relations
     * @param-immediately-invoked-callable $mapper
     * @param (Closure(TModel): TResult)|null $mapper
     *
     * @return ($mapper is null ? TModel : TResult)
     *
     * @throws RecordNotFoundException
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function findOrFail(
        string $modelClass,
        string $column,
        int|string $value,
        array $relations = [],
        string $entityTypeName = 'Record',
        ?Closure $mapper = null,
    ): mixed {
        $model = $this->find($modelClass, $column, $value, $relations);

        if ($model === null) {
            throw new RecordNotFoundException($entityTypeName, $value);
        }

        return $mapper !== null ? $mapper($model) : $model;
    }

    /**
     * @template TModel of Model
     *
     * @param class-string<TModel> $modelClass
     * @param array<string, bool|int|string> $criteria
     * @param list<string> $relations
     *
     * @return TModel|null
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function firstWhereAll(
        string $modelClass,
        array $criteria,
        array $relations = [],
    ): ?Model {
        /** @var TModel|null */
        return $this->dbGateway->query(
            static function () use ($modelClass, $criteria, $relations): ?Model {
                $query = $modelClass::query();

                foreach ($criteria as $column => $value) {
                    $query->where($column, $value);
                }

                if ($relations !== []) {
                    $query->with($relations);
                }

                return $query->first();
            },
        );
    }

    /**
     * @param class-string<Model> $modelClass
     * @param list<int|string> $values
     * @param list<string> $relations
     *
     * @return Collection<int, Model>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function findMany(
        string $modelClass,
        string $column,
        array $values,
        array $relations = [],
    ): Collection {
        return $this->dbGateway->query(
            static function () use ($modelClass, $column, $values, $relations): Collection {
                $query = $modelClass::query()->whereIn($column, $values);

                if ($relations !== []) {
                    $query->with($relations);
                }

                return $query->get();
            },
        );
    }

    /**
     * @template TModel of Model
     * @template TResult
     *
     * @param class-string<TModel> $modelClass
     * @param list<string> $relations
     * @param-immediately-invoked-callable $mapper
     * @param (Closure(TModel): TResult)|null $mapper
     * @param positive-int $chunkSize
     *
     * @return Generator<int, ($mapper is null ? TModel : TResult)>
     */
    public function streamAll(
        string $modelClass,
        array $relations = [],
        ?Closure $mapper = null,
        int $chunkSize = 100,
    ): Generator {
        $query = $modelClass::query();

        if ($relations !== []) {
            $query->with($relations);
        }

        $lazyCollection = $query->lazy($chunkSize);

        foreach ($lazyCollection as $model) {
            /** @var TModel $model */
            yield $mapper !== null ? $mapper($model) : $model;
        }
    }

    /**
     * @template TModel of Model
     * @template TResult
     *
     * @param class-string<TModel> $modelClass
     * @param-immediately-invoked-callable $scope
     * @param Closure(Builder<covariant Model>): void $scope
     * @param list<string> $relations
     * @param-immediately-invoked-callable $mapper
     * @param Closure(TModel): TResult $mapper
     *
     * @return PaginatedList<TResult>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function paginate(
        string $modelClass,
        Closure $scope,
        array $relations,
        Closure $mapper,
        int $perPage,
        int $page,
    ): PaginatedList {
        /** @var PaginatedList<TResult> */
        return $this->dbGateway->query(static function () use ($modelClass, $scope, $relations, $mapper, $perPage, $page): PaginatedList {
            $query = $modelClass::query();

            $scope($query);

            if ($relations !== []) {
                $query->with($relations);
            }

            $paginator = $query->paginate(perPage: $perPage, page: $page);

            /** @var list<TResult> $items */
            $items = $paginator->getCollection()
                ->map(static function (Model $model) use ($mapper): mixed {
                    /** @var TModel $model */
                    return $mapper($model);
                })
                ->all();

            return PaginatedList::fromPage(
                items: $items,
                total: $paginator->total(),
                perPage: $paginator->perPage(),
                currentPage: $paginator->currentPage(),
            );
        });
    }

    /**
     * @param array<string, mixed> $preparedRow
     * @param list<string> $uniqueBy
     * @param list<string>|null $explicitUpdate
     *
     * @return list<string>
     */
    private static function computeUpdateColumns(
        array $preparedRow,
        array $uniqueBy,
        ?array $explicitUpdate,
    ): array {
        if ($explicitUpdate !== null) {
            return \array_values(\array_filter(
                $explicitUpdate,
                static fn(string $col): bool => $col !== 'id',
            ));
        }

        return \array_values(\array_filter(
            \array_keys($preparedRow),
            static fn(string $col): bool => $col !== 'id' && !\in_array($col, $uniqueBy, true),
        ));
    }

    /**
     * @param class-string<Model> $modelClass
     * @param array<string, mixed> $attributes
     * @param list<string> $uniqueBy
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function upsertOne(
        string $modelClass,
        array $attributes,
        array $uniqueBy,
    ): void {
        $this->dbGateway->transact(
            static function () use ($modelClass, $attributes, $uniqueBy): int {
                $preparedRows = $modelClass::query()->fillForInsert([$attributes]);
                $updateColumns = self::computeUpdateColumns($preparedRows[0] ?? [], $uniqueBy, null);

                return $modelClass::upsert($preparedRows, $uniqueBy, $updateColumns);
            },
        );
    }

    /**
     * @param class-string<Model> $modelClass
     * @param list<array<string, mixed>> $rows
     * @param list<string> $uniqueBy
     * @param list<string>|null $update
     * @param int $batchSize
     * @param string $identifierColumn
     *
     * @throws ExternalServiceUnavailableException
     */
    public function batchUpsertMany(
        string $modelClass,
        array $rows,
        array $uniqueBy,
        ?array $update = null,
        int $batchSize = 500,
        string $identifierColumn = 'external_id',
    ): SaveManyResult {
        if ($rows === []) {
            return new SaveManyResult(succeeded: 0, failed: 0, failedReferences: []);
        }

        $modelName = \class_basename($modelClass);
        /** @var positive-int $safeBatchSize */
        $safeBatchSize = \max(1, $batchSize);
        $batches = \array_chunk($rows, $safeBatchSize);

        Log::debug('Starting batch upsert', [
            'model' => $modelName,
            'total_rows' => \count($rows),
            'batch_size' => $safeBatchSize,
            'total_batches' => \count($batches),
        ]);

        $succeeded = 0;
        $failed = 0;
        /** @var list<int|string> $failedReferences */
        $failedReferences = [];

        foreach ($batches as $batchIndex => $batch) {
            try {
                $this->upsertMany($modelClass, $batch, $uniqueBy, $update);
                $succeeded += \count($batch);
            } catch (ExternalServiceUnavailableException $e) {
                throw $e;
            } catch (DatabaseOperationFailedException|DuplicateRecordException $e) {
                Log::warning('Bulk upsert failed, falling back to per-row processing', [
                    'model' => $modelName,
                    'batch' => $batchIndex + 1,
                    'batch_size' => \count($batch),
                    'error' => $e->getMessage(),
                ]);

                $result = $this->upsertOneByOne(
                    $modelClass,
                    $batch,
                    $uniqueBy,
                    $update,
                    $identifierColumn,
                );

                $succeeded += $result->succeeded;
                $failed += $result->failed;
                $failedReferences = [...$failedReferences, ...$result->failedReferences];
            }
        }

        Log::info('Batch upsert completed', [
            'model' => $modelName,
            'total_rows' => \count($rows),
            'succeeded' => $succeeded,
            'failed' => $failed,
        ]);

        return new SaveManyResult(
            succeeded: $succeeded,
            failed: $failed,
            failedReferences: $failedReferences,
        );
    }

    /**
     * @param class-string<Model> $modelClass
     * @param list<array<string, mixed>> $rows
     * @param list<string> $uniqueBy
     * @param list<string>|null $update
     *
     * @return int
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function upsertMany(
        string $modelClass,
        array $rows,
        array $uniqueBy,
        ?array $update = null,
    ): int {
        if ($rows === []) {
            return 0;
        }

        return $this->dbGateway->transact(
            static function () use ($modelClass, $rows, $uniqueBy, $update): int {
                $preparedRows = $modelClass::query()->fillForInsert($rows);
                $updateColumns = self::computeUpdateColumns($preparedRows[0] ?? [], $uniqueBy, $update);

                return $modelClass::upsert($preparedRows, $uniqueBy, $updateColumns);
            },
        );
    }

    /**
     * @param class-string<Model> $modelClass
     * @param list<array<string, mixed>> $rows
     * @param list<string> $uniqueBy
     * @param list<string>|null $update
     * @param string $identifierColumn
     *
     * @throws ExternalServiceUnavailableException
     */
    private function upsertOneByOne(
        string $modelClass,
        array $rows,
        array $uniqueBy,
        ?array $update = null,
        string $identifierColumn = 'external_id',
    ): SaveManyResult {
        $modelName = \class_basename($modelClass);
        $succeeded = 0;
        $failed = 0;
        /** @var list<int|string> $failedReferences */
        $failedReferences = [];

        foreach ($rows as $row) {
            try {
                $this->dbGateway->transact(
                    static function () use ($modelClass, $row, $uniqueBy, $update): int {
                        $preparedRows = $modelClass::query()->fillForInsert([$row]);
                        $updateColumns = self::computeUpdateColumns($preparedRows[0] ?? [], $uniqueBy, $update);

                        return $modelClass::upsert($preparedRows, $uniqueBy, $updateColumns);
                    },
                );

                $succeeded++;
            } catch (ExternalServiceUnavailableException $e) {
                throw $e;
            } catch (DatabaseOperationFailedException|DuplicateRecordException $e) {
                $failed++;
                /** @var int|string $identifier */
                $identifier = $row[$identifierColumn] ?? 'unknown';
                $failedReferences[] = $identifier;

                Log::error('Per-row upsert failed', [
                    'model' => $modelName,
                    'identifier' => $identifier,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($failed > 0) {
            Log::warning('Per-row fallback completed with failures', [
                'model' => $modelName,
                'total' => \count($rows),
                'succeeded' => $succeeded,
                'failed' => $failed,
            ]);
        } else {
            Log::debug('Per-row fallback completed successfully', [
                'model' => $modelName,
                'succeeded' => $succeeded,
            ]);
        }

        return new SaveManyResult(
            succeeded: $succeeded,
            failed: $failed,
            failedReferences: $failedReferences,
        );
    }

    /**
     * @param class-string<Model> $modelClass
     * @param list<array<string, mixed>> $rows
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function insertMany(string $modelClass, array $rows): bool
    {
        if ($rows === []) {
            return true;
        }

        $modelName = \class_basename($modelClass);
        $count = \count($rows);

        $result = $this->dbGateway->transact(
            static function () use ($modelClass, $rows): bool {
                $preparedRows = $modelClass::query()->fillForInsert($rows);

                return $modelClass::insert($preparedRows);
            },
        );

        Log::debug('Bulk insert completed', [
            'model' => $modelName,
            'count' => $count,
        ]);

        return $result;
    }

    /**
     * @param class-string<Model> $modelClass
     * @param array<string, mixed> $attributes
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function insertOrIgnore(string $modelClass, array $attributes): bool
    {
        return $this->dbGateway->transact(
            static function () use ($modelClass, $attributes): bool {
                $preparedRows = $modelClass::query()->fillForInsert([$attributes]);

                return $modelClass::query()->insertOrIgnore($preparedRows) > 0;
            },
        );
    }

    /**
     * @param class-string<Model> $modelClass
     * @param array<string, mixed> $attributes
     *
     * @return string
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws RuntimeException
     */
    public function insertOne(string $modelClass, array $attributes): string
    {
        return $this->dbGateway->transact(
            static function () use ($modelClass, $attributes): string {
                /** @var list<array<string, mixed>> $preparedRows */
                $preparedRows = $modelClass::query()->fillForInsert([$attributes]);

                $preparedRow = \array_shift($preparedRows);

                if ($preparedRow === null) {
                    throw new RuntimeException('fillForInsert returned empty array');
                }

                if (!isset($preparedRow['id']) || !\is_string($preparedRow['id'])) {
                    throw new RuntimeException('Prepared row missing string id key');
                }

                $modelClass::insert([$preparedRow]);

                return $preparedRow['id'];
            },
        );
    }

    /**
     * @param class-string<Model> $modelClass
     * @param array<string, mixed> $data
     *
     * @return int
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function updateWhere(
        string $modelClass,
        string $column,
        int|string $value,
        array $data,
    ): int {
        $modelName = \class_basename($modelClass);

        $affected = $this->dbGateway->transact(
            static fn(): int => $modelClass::query()
                ->where($column, $value)
                ->update($data),
        );

        Log::debug('Update completed', [
            'model' => $modelName,
            'column' => $column,
            'value' => $value,
            'affected' => $affected,
        ]);

        return $affected;
    }

    /**
     * @param class-string<Model> $modelClass
     * @param array<string, bool|int|string> $criteria
     * @param array<string, mixed> $data
     *
     * @return int
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function updateWhereAll(string $modelClass, array $criteria, array $data): int
    {
        $modelName = \class_basename($modelClass);

        $affected = $this->dbGateway->transact(
            static function () use ($modelClass, $criteria, $data): int {
                $query = $modelClass::query();

                foreach ($criteria as $column => $value) {
                    $query->where($column, $value);
                }

                return $query->update($data);
            },
        );

        Log::debug('Compound update completed', [
            'model' => $modelName,
            'criteria' => $criteria,
            'affected' => $affected,
        ]);

        return $affected;
    }

    /**
     * @param class-string<Model> $modelClass
     *
     * @return int
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteWhere(string $modelClass, string $column, int|string $value): int
    {
        $modelName = \class_basename($modelClass);

        $deleted = $this->dbGateway->transact(
            /**
             * @return int
             */
            static function () use ($modelClass, $column, $value): int {
                /** @var int */
                return $modelClass::query()
                    ->where($column, $value)
                    ->delete();
            },
        );

        Log::debug('Delete completed', [
            'model' => $modelName,
            'column' => $column,
            'value' => $value,
            'deleted' => $deleted,
        ]);

        return $deleted;
    }

    /**
     * @param class-string<Model> $modelClass
     * @param array<string, bool|int|string> $criteria
     *
     * @return int
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteWhereAll(string $modelClass, array $criteria): int
    {
        $modelName = \class_basename($modelClass);

        $deleted = $this->dbGateway->transact(
            static function () use ($modelClass, $criteria): int {
                $query = $modelClass::query();

                foreach ($criteria as $column => $value) {
                    $query->where($column, $value);
                }

                /** @var int */
                return $query->delete();
            },
        );

        Log::debug('Compound delete completed', [
            'model' => $modelName,
            'criteria' => $criteria,
            'deleted' => $deleted,
        ]);

        return $deleted;
    }

    /**
     * @param class-string<Model> $modelClass
     * @param array<string, bool|int|string> $criteria
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteWhereAllBetween(string $modelClass, array $criteria, string $column, string $from, string $to): int
    {
        $deleted = $this->dbGateway->transact(
            static function () use ($modelClass, $criteria, $column, $from, $to): int {
                $query = $modelClass::query();

                foreach ($criteria as $criterion => $value) {
                    $query->where($criterion, $value);
                }

                /** @var int */
                return $query->whereBetween($column, [$from, $to])->delete();
            },
        );

        Log::debug('Range delete completed', [
            'model' => \class_basename($modelClass),
            'criteria' => $criteria,
            'column' => $column,
            'deleted' => $deleted,
        ]);

        return $deleted;
    }

    /**
     * @param class-string<Model> $modelClass
     * @param list<int|string> $values
     *
     * @return int
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteWhereIn(string $modelClass, string $column, array $values): int
    {
        if ($values === []) {
            return 0;
        }

        $modelName = \class_basename($modelClass);

        $deleted = $this->dbGateway->transact(
            static function () use ($modelClass, $column, $values): int {
                /** @var int */
                return $modelClass::query()
                    ->whereIn($column, $values)
                    ->delete();
            },
        );

        Log::debug('Bulk delete completed', [
            'model' => $modelName,
            'column' => $column,
            'count' => \count($values),
            'deleted' => $deleted,
        ]);

        return $deleted;
    }

    /**
     * @param class-string<Model> $modelClass
     * @param list<int|string> $notInValues
     *
     * @return int
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteWhereNotIn(
        string $modelClass,
        string $whereColumn,
        int|string $whereValue,
        string $notInColumn,
        array $notInValues,
    ): int {
        $modelName = \class_basename($modelClass);

        $deleted = $this->dbGateway->transact(
            static function () use ($modelClass, $whereColumn, $whereValue, $notInColumn, $notInValues): int {
                $query = $modelClass::query()->where($whereColumn, $whereValue);

                if ($notInValues !== []) {
                    $query->whereNotIn($notInColumn, $notInValues);
                }

                /** @var int */
                return $query->delete();
            },
        );

        Log::debug('Conditional delete completed', [
            'model' => $modelName,
            'where' => [$whereColumn => $whereValue],
            'not_in' => $notInColumn,
            'excluded_count' => \count($notInValues),
            'deleted' => $deleted,
        ]);

        return $deleted;
    }

    /**
     * @param class-string<Model> $modelClass
     * @param list<int|string> $whereInValues
     * @param list<int|string> $notInValues
     *
     * @return int
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function deleteWhereInAndNotIn(
        string $modelClass,
        string $whereInColumn,
        array $whereInValues,
        string $notInColumn,
        array $notInValues,
    ): int {
        if ($whereInValues === []) {
            return 0;
        }

        $modelName = \class_basename($modelClass);

        $deleted = $this->dbGateway->transact(
            static function () use ($modelClass, $whereInColumn, $whereInValues, $notInColumn, $notInValues): int {
                $query = $modelClass::query()->whereIn($whereInColumn, $whereInValues);

                if ($notInValues !== []) {
                    $query->whereNotIn($notInColumn, $notInValues);
                }

                /** @var int */
                return $query->delete();
            },
        );

        Log::debug('Bulk orphan delete completed', [
            'model' => $modelName,
            'where_in' => $whereInColumn,
            'parent_count' => \count($whereInValues),
            'not_in' => $notInColumn,
            'excluded_count' => \count($notInValues),
            'deleted' => $deleted,
        ]);

        return $deleted;
    }

    /**
     * @param class-string<Model> $modelClass
     * @param non-empty-list<int|string> $idsToKeep
     *
     * @return int
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function reconcileWhereNotIn(string $modelClass, string $column, array $idsToKeep): int
    {
        $modelName = \class_basename($modelClass);

        $deleted = $this->dbGateway->transact(
            static function () use ($modelClass, $column, $idsToKeep): int {
                /** @var int */
                return $modelClass::query()
                    ->whereNotIn($column, $idsToKeep)
                    ->delete();
            },
        );

        Log::debug('Reconcile delete completed', [
            'model' => $modelName,
            'column' => $column,
            'excluded_count' => \count($idsToKeep),
            'deleted' => $deleted,
        ]);

        return $deleted;
    }
}
