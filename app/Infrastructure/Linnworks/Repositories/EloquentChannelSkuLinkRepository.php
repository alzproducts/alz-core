<?php

declare(strict_types=1);

namespace App\Infrastructure\Linnworks\Repositories;

use App\Application\Contracts\Linnworks\ChannelSkuLinkRepositoryInterface;
use App\Application\Linnworks\DTOs\ChannelSkuLinkDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Linnworks\Models\ChannelSkuLinkModel;
use App\Infrastructure\Repositories\AbstractEloquentRepository;

/**
 * @extends AbstractEloquentRepository<ChannelSkuLinkDTO>
 */
final class EloquentChannelSkuLinkRepository extends AbstractEloquentRepository implements ChannelSkuLinkRepositoryInterface
{
    /** @var class-string<ChannelSkuLinkModel> */
    private const string MODEL_CLASS = ChannelSkuLinkModel::class;

    private const array UPSERT_KEYS = ['stock_item_id', 'source', 'sub_source', 'channel_sku'];

    private const array UPDATE_COLUMNS = ['updated_at'];

    private const int CHUNK = 500;

    /**
     * {@inheritDoc}
     *
     * @param non-empty-list<ChannelSkuLinkDTO> $links
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function mirror(array $links): int
    {
        $rows = \array_map($this->entityToAttributes(...), $links);
        $keep = \array_fill_keys(\array_map($this->getEntityIdentifier(...), $links), true);

        // intentional: upsertMany, not saveManyBulk — its per-row fallback swallows failures, and a failed write must roll the whole mirror back.
        return $this->eloquentGateway->transact(function () use ($rows, $keep): int {
            foreach (\array_chunk($rows, self::CHUNK) as $chunk) {
                $this->eloquentGateway->upsertMany(self::MODEL_CLASS, $chunk, self::UPSERT_KEYS, self::UPDATE_COLUMNS);
            }

            return $this->deleteAllExcept($keep);
        });
    }

    /**
     * @param array<string, true> $keep link identifiers
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    private function deleteAllExcept(array $keep): int
    {
        $staleIds = [];
        foreach (ChannelSkuLinkModel::query()->get(['id', ...self::UPSERT_KEYS]) as $model) {
            if (!isset($keep[$this->getEntityIdentifier($model->toDomain())])) {
                $staleIds[] = $model->id;
            }
        }

        $deleted = 0;
        foreach (\array_chunk($staleIds, self::CHUNK) as $chunk) {
            $deleted += $this->eloquentGateway->deleteWhereIn(self::MODEL_CLASS, 'id', $chunk);
        }

        return $deleted;
    }

    protected function getModelClass(): string
    {
        return self::MODEL_CLASS;
    }

    protected function getEntityIdentifier(object $entity): string
    {
        /** @var ChannelSkuLinkDTO $entity */
        // intentional: only the id is lower-cased — Linnworks returns ids in either case, but a SKU's case is its own.
        return \implode("\n", [\mb_strtolower($entity->stockItemId->value ?? ''), $entity->source, $entity->subSource, $entity->channelSku]);
    }

    /**
     * @param ChannelSkuLinkDTO $entity
     *
     * @return array<string, mixed>
     */
    protected function entityToAttributes(object $entity): array
    {
        return [
            'stock_item_id' => $entity->stockItemId?->value,
            'source' => $entity->source,
            'sub_source' => $entity->subSource,
            'channel_sku' => $entity->channelSku,
            ...ChannelSkuLinkModel::fromDomainAttributes($entity),
        ];
    }

    protected function getUpsertKeys(): array
    {
        return self::UPSERT_KEYS;
    }
}
