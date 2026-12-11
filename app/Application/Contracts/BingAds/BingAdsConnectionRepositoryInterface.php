<?php

declare(strict_types=1);

namespace App\Application\Contracts\BingAds;

use App\Domain\BingAds\ValueObjects\BingAdsConnection;
use App\Domain\Exceptions\Api\CorruptApiKeyException;
use App\Domain\Exceptions\Api\ExternalServiceUnavailableException;
use App\Domain\Exceptions\Api\KeyEncryptionFailedException;
use App\Domain\Exceptions\Infrastructure\DatabaseOperationFailedException;
use App\Domain\Exceptions\Infrastructure\DuplicateRecordException;

interface BingAdsConnectionRepositoryInterface
{
    /**
     * The stored connection only when it descends from this seed token hash; a row from another chain is never decrypted.
     *
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws CorruptApiKeyException
     */
    public function findForSeed(string $seedTokenHash): ?BingAdsConnection;

    /**
     * @throws DatabaseOperationFailedException
     * @throws DuplicateRecordException
     * @throws ExternalServiceUnavailableException
     * @throws KeyEncryptionFailedException
     */
    public function save(BingAdsConnection $connection): void;
}
