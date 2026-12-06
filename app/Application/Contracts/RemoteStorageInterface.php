<?php

declare(strict_types=1);

namespace App\Application\Contracts;

use App\Domain\Exceptions\Infrastructure\StorageOperationFailedException;
use DateTimeImmutable;

interface RemoteStorageInterface
{
    /**
     * @throws StorageOperationFailedException
     */
    public function put(string $path, string $content): void;

    /**
     * @throws StorageOperationFailedException
     */
    public function temporaryUrl(string $path, DateTimeImmutable $expiration): string;

    /**
     * @throws StorageOperationFailedException
     */
    public function exists(string $path): bool;
}
