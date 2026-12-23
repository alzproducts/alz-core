<?php

declare(strict_types=1);

namespace App\Application\Contracts\QuickBooks;

use App\Application\QuickBooks\Results\QuickBooksConnectionDTO;
use App\Domain\Exceptions\Api\CorruptApiKeyException;
use App\Domain\Exceptions\Api\KeyEncryptionFailedException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface QuickBooksConnectionRepositoryInterface
{
    /**
     * @throws DatabaseExceptionInterface
     * @throws CorruptApiKeyException
     */
    public function find(): ?QuickBooksConnectionDTO;

    /**
     * @throws DatabaseExceptionInterface
     * @throws KeyEncryptionFailedException
     */
    public function save(QuickBooksConnectionDTO $connection): void;

    /**
     * @throws DatabaseExceptionInterface
     */
    public function delete(): void;
}
