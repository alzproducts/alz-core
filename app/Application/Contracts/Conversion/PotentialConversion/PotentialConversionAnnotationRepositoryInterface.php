<?php

declare(strict_types=1);

namespace App\Application\Contracts\Conversion\PotentialConversion;

use App\Application\Conversion\PotentialConversion\Commands\UpsertAnnotationCommand;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface PotentialConversionAnnotationRepositoryInterface
{
    /**
     * @throws DatabaseExceptionInterface
     */
    public function upsert(UpsertAnnotationCommand $command): void;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function markDismissed(string $sourceId): void;

    /**
     * Records the quote answer for a lead about to be sent, and holds off a dismissal until the transaction ends.
     *
     * @return bool False, with nothing written, when the lead is dismissed.
     *
     * @throws DatabaseExceptionInterface
     */
    public function claimForSending(string $sourceId, bool $isPotentialQuote): bool;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function markNoQuoteExpected(string $sourceId): bool;
}
