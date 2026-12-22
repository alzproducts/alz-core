<?php

declare(strict_types=1);

namespace App\Infrastructure\Operations\Repositories;

use App\Application\Contracts\Operations\SkuChangeRepositoryInterface;
use App\Application\Inventory\DTOs\OverdueSkuChangeDTO;
use App\Application\Inventory\Enums\SkuChangeStatus;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Inventory\Enums\SkuUpdateReason;
use App\Infrastructure\Database\DatabaseGateway;
use App\Infrastructure\Operations\Models\SkuChangeModel;
use Carbon\CarbonImmutable;
use DateTimeImmutable;

final readonly class EloquentSkuChangeRepository implements SkuChangeRepositoryInterface
{
    public function __construct(
        private DatabaseGateway $gateway,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function create(
        string $oldSku,
        Sku $newSku,
        SkuUpdateReason $reason,
    ): string {
        /** @var SkuChangeModel $model */
        $model = $this->gateway->transact(
            static function () use ($oldSku, $newSku, $reason): SkuChangeModel {
                $model = new SkuChangeModel();
                $model->old_sku = $oldSku;
                $model->new_sku = $newSku->value;
                $model->reason = $reason->value;
                $model->status = SkuChangeStatus::Started;
                $model->save();

                return $model;
            },
        );

        return $model->id;
    }

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function transition(
        string $id,
        SkuChangeStatus $from,
        SkuChangeStatus $to,
        ?string $errorMessage = null,
    ): bool {
        return $this->gateway->transact(
            static fn(): int => SkuChangeModel::query()
                ->where('id', $id)
                ->where('status', $from)
                ->update([
                    'status' => $to,
                    'error_message' => $errorMessage,
                    'completed_at' => $to === SkuChangeStatus::Completed ? CarbonImmutable::now() : null,
                ]),
        ) === 1;
    }

    /**
     * @return list<OverdueSkuChangeDTO>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function findInProgressStartedBefore(DateTimeImmutable $startedBefore): array
    {
        return $this->gateway->query(
            static fn(): array => \array_values(SkuChangeModel::query()
                ->whereIn('status', SkuChangeStatus::inProgress())
                ->where('created_at', '<', $startedBefore)
                ->orderBy('created_at')
                ->get()
                ->map(static fn(SkuChangeModel $model): OverdueSkuChangeDTO => new OverdueSkuChangeDTO(
                    changeId: $model->id,
                    oldSku: $model->old_sku,
                    newSku: $model->new_sku,
                    status: $model->status,
                ))
                ->all()),
        );
    }
}
