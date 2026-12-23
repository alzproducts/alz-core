<?php

declare(strict_types=1);

namespace App\RuleFixture\DatabaseThrows;

use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

/**
 * @throws DuplicateRecordException
 */
interface OrderStore
{
    /**
     * @throws DatabaseOperationFailedException On query failure
     * @throws DuplicateRecordException
     */
    public function saveBoth(): void;

    /**
     * @throws DatabaseOperationFailedException
     */
    public function saveOne(): void;

    /**
     * Turns a DuplicateRecordException into an update.
     *
     * @throws DatabaseOperationFailedException
     */
    public function saveWithProse(): void;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function saveWithParent(): void;
}
