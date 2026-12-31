<?php

declare(strict_types=1);

namespace App\Application\Contracts\BingAds;

use App\Application\BingAds\Results\BingAdsConnectionDTO;
use App\Domain\Exceptions\Api\CorruptApiKeyException;
use App\Domain\Exceptions\Api\KeyEncryptionFailedException;
use App\Domain\Exceptions\Contracts\DatabaseExceptionInterface;

interface BingAdsConnectionRepositoryInterface
{
    /**
     * @throws DatabaseExceptionInterface
     * @throws CorruptApiKeyException
     */
    public function find(): ?BingAdsConnectionDTO;

    /**
     * @throws DatabaseExceptionInterface
     * @throws KeyEncryptionFailedException
     */
    public function save(BingAdsConnectionDTO $connection): void;
}
