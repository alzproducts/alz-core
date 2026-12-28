<?php

declare(strict_types=1);

namespace App\Application\Contracts\Operations;

use App\Application\Inventory\DTOs\OverdueSkuChangeDTO;
use App\Application\Inventory\Enums\SkuChangeStatus;
use App\Domain\Catalog\Product\ValueObjects\Sku;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Inventory\Enums\SkuUpdateReason;
use DateTimeImmutable;

interface SkuChangeRepositoryInterface
{
    /**
     * @return string the id of the new change, which is in the started status
     *
     * @throws DatabaseExceptionInterface
     */
    public function create(
        string $oldSku,
        Sku $newSku,
        SkuUpdateReason $reason,
    ): string;

    /**
     * @return bool false when the change was not in the expected status, and so was left alone
     *
     * @throws DatabaseExceptionInterface
     */
    public function transition(
        string $id,
        SkuChangeStatus $from,
        SkuChangeStatus $to,
        ?string $errorMessage = null,
    ): bool;

    /**
     * @return list<OverdueSkuChangeDTO> changes still in progress that began before the given time, oldest first
     *
     * @throws DatabaseExceptionInterface
     */
    public function findInProgressStartedBefore(DateTimeImmutable $startedBefore): array;
}
