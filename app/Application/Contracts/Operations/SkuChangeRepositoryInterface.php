<?php

declare(strict_types=1);

namespace App\Application\Contracts\Operations;

use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\Inventory\Enums\SkuUpdateReason;

interface SkuChangeRepositoryInterface
{
    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function create(
        string $oldSku,
        Sku $newSku,
        SkuUpdateReason $reason,
    ): string;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function markComplete(string $id): void;

    /**
     * @throws DatabaseOperationFailedException
     * @throws ExternalServiceUnavailableException
     * @throws DuplicateRecordException
     */
    public function recordError(string $id, string $errorMessage): void;
}
