<?php

declare(strict_types=1);

namespace App\Infrastructure\Ingest\Checkout\Repositories;

use App\Application\Checkout\Commands\BasketSnapshotCommand;
use App\Application\Contracts\Checkout\BasketSnapshotRepositoryInterface;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Infrastructure\Ingest\Checkout\Mappers\BasketSnapshotMapper;
use App\Infrastructure\Ingest\Checkout\Models\BasketSnapshotModel;
use App\Infrastructure\Persistence\EloquentGateway;
use RuntimeException;

final readonly class EloquentBasketSnapshotRepository implements BasketSnapshotRepositoryInterface
{
    public function __construct(
        private EloquentGateway $gateway,
    ) {}

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws RuntimeException
     */
    public function save(BasketSnapshotCommand $snapshot): string
    {
        return $this->gateway->insertOne(
            BasketSnapshotModel::class,
            BasketSnapshotMapper::toModelAttributes($snapshot),
        );
    }
}
