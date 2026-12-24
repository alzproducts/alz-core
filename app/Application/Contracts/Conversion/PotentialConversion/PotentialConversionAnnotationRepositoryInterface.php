<?php

declare(strict_types=1);

namespace App\Application\Contracts\Conversion\PotentialConversion;

use App\Application\Conversion\PotentialConversion\Commands\UpsertAnnotationCommand;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

interface PotentialConversionAnnotationRepositoryInterface
{
    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function upsert(UpsertAnnotationCommand $command): void;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function markDismissed(string $sourceId): void;

    /**
     * Records the quote answer for a lead about to be sent, and holds off a dismissal until the transaction ends.
     *
     * @return bool False, with nothing written, when the lead is dismissed.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function claimForSending(string $sourceId, bool $isPotentialQuote): bool;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     */
    public function markNoQuoteExpected(string $sourceId): bool;
}
