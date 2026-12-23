<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Application\Catalog\DTOs\StaleProductImageDTO;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use DateTimeImmutable;

interface StaleProductImageQueryRepositoryInterface
{
    /**
     * Images with a staff-uploaded current master that has not failed, and either a shop copy made with older settings or a step that has not finished.
     * An image whose product is gone, or that was taken off its product after this master went live, is left out.
     *
     * @param int $settingsVersion The current one
     * @param DateTimeImmutable $unfinishedSince A step counts as unfinished when the one before it ended at this time or earlier
     *
     * @return list<StaleProductImageDTO>
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function staleImages(int $settingsVersion, DateTimeImmutable $unfinishedSince): array;
}
