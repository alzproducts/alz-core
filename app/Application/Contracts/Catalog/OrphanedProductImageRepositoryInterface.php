<?php

declare(strict_types=1);

namespace App\Application\Contracts\Catalog;

use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;
use App\Domain\ValueObjects\Uuid;
use DateTimeImmutable;

/**
 * An image is orphaned when it was last on its product, got its last master, and had its product become inactive or deleted at the given time or earlier.
 */
interface OrphanedProductImageRepositoryInterface
{
    /**
     * Takes the clean-up date off every image that is not orphaned any more.
     *
     * @return int How many images lost their date
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function cancelCleanups(DateTimeImmutable $unusedSince): int;

    /**
     * Gives every orphaned image without a clean-up date this one.
     *
     * @return int How many images got the date
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function scheduleCleanups(DateTimeImmutable $unusedSince, DateTimeImmutable $cleanupAt): int;

    /**
     * @return list<Uuid> Every image whose clean-up date has come
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function dueForCleanup(DateTimeImmutable $now): array;

    /**
     * Locks the image's record until the caller's transaction ends.
     *
     * @return bool Whether the image is still orphaned and its clean-up date has come
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function lockForCleanup(Uuid $imageId, DateTimeImmutable $unusedSince, DateTimeImmutable $now): bool;

    /**
     * Deletes the image's record and the records of its masters.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function delete(Uuid $imageId): void;
}
